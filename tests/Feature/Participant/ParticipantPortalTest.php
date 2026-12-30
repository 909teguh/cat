<?php

use App\Enums\ActivityEvent;
use App\Enums\EnrollmentStatus;
use App\Livewire\Participant\Login;
use App\Livewire\Participant\Onboarding;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Services\Exam\ExamSubmitter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

afterEach(function () {
    Date::setTestNow();
    RateLimiter::clear('participant-login:'.sha1('000000000000000001|127.0.0.1'));
});

function newPortalEnrollment(ExamSession $session): Enrollment
{
    return Enrollment::factory()->create([
        'exam_session_id' => $session->getKey(),
        'participant_id' => Participant::factory()->create([
            'nip' => '000000000000000001',
            'name' => 'Peserta Uji',
        ])->getKey(),
        'device_id' => null,
    ]);
}

test('participant login page renders without answer keys', function () {
    $this->get(route('participant.login'))
        ->assertOk()
        ->assertSee('Masuk Peserta Ujian')
        ->assertSee('PIN Sesi');
});

test('participant can login with NIP, token, and PIN and is redirected to onboarding', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['pin' => '123456']);
    $enrollment = newPortalEnrollment($scenario['session']);

    Livewire::test(Login::class)
        ->set('nip', $enrollment->participant->nip)
        ->set('token', $enrollment->token)
        ->set('pin', '123456')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('participant.onboarding'));

    expect(Auth::guard('participant')->check())->toBeTrue()
        ->and(session('participant.enrollment_id'))->toBe($enrollment->getKey())
        ->and($enrollment->fresh()->device_id)->not->toBeNull();
});

test('participant login is rate limited after repeated failures', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['pin' => '123456']);
    $enrollment = newPortalEnrollment($scenario['session']);

    $component = Livewire::test(Login::class)
        ->set('nip', $enrollment->participant->nip)
        ->set('token', $enrollment->token)
        ->set('pin', '000000');

    for ($i = 0; $i < 5; $i++) {
        $component->call('submit')->assertHasErrors('login');
    }

    $component->call('submit')->assertHasErrors('login');
    expect(collect($component->errors()->get('login'))->first())->toContain('Terlalu banyak percobaan login');

    $component->set('pin', '123456')->call('submit')->assertHasErrors('login');
    expect(Auth::guard('participant')->check())->toBeFalse();
});

test('guest is redirected from participant pages to participant login', function () {
    $this->get(route('participant.onboarding'))->assertRedirect(route('participant.login'));
    $this->get(route('participant.exam'))->assertRedirect(route('participant.login'));
});

test('participant cannot enter exam page from a different device', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario();
    $enrollment = startEnrollment($scenario['session'], 'device-a');
    actingAsParticipant($this, $enrollment, 'device-b');

    $this->get(route('participant.exam'))->assertRedirect(route('participant.login'));
});

test('onboarding requires identity confirmation, rules, and simulation before starting', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2]);
    $enrollment = newPortalEnrollment($scenario['session']);
    actingAsParticipant($this, $enrollment, 'device-a');

    $this->get(route('participant.onboarding'))->assertOk()->assertSee('Konfirmasi Data Diri');

    Livewire::withCookie((string) config('exam.device_cookie'), 'device-a')
        ->test(Onboarding::class)
        ->call('confirmIdentity')
        ->assertHasErrors('identity')
        ->set('identityConfirmed', true)
        ->call('confirmIdentity')
        ->assertHasNoErrors()
        ->assertSet('step', 2)
        ->call('completeRules')
        ->assertHasErrors('simulationChoice')
        ->set('simulationChoice', 'C')
        ->call('completeRules')
        ->assertHasNoErrors()
        ->assertSet('step', 3)
        ->call('start')
        ->assertHasNoErrors()
        ->assertRedirect(route('participant.exam'));

    expect($enrollment->fresh()->hasStarted())->toBeTrue()
        ->and($enrollment->fresh()->questions()->count())->toBe(2);
});

test('exam page renders safe payload without answer keys, weights, passing grade, or score', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 3, 'composition_count' => 2]);
    $enrollment = startEnrollment($scenario['session'], 'device-a');
    actingAsParticipant($this, $enrollment, 'device-a');

    $response = $this->get(route('participant.exam'));

    $response->assertOk()
        ->assertSee('Ragu-ragu')
        ->assertSee('Sisa waktu')
        ->assertDontSee('is_correct')
        ->assertDontSee('correct_option')
        ->assertDontSee('"weight"', false)
        ->assertDontSee('passing_grade')
        ->assertDontSee('"score"', false)
        ->assertDontSee('correctOption');
});

test('answer endpoint saves answers and never returns live score or answer keys', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2]);
    $enrollment = startEnrollment($scenario['session'], 'device-a');
    actingAsParticipant($this, $enrollment, 'device-a');
    $item = $enrollment->questions()->firstOrFail();
    $correctKey = $item->correctOption()['key'];

    $response = $this->postJson(route('participant.exam.answer'), [
        'question_id' => $item->getKey(),
        'option_key' => $correctKey,
        'revision' => 1,
    ]);

    $response->assertOk()
        ->assertJsonPath('accepted', true)
        ->assertJsonPath('selected_option_key', $correctKey)
        ->assertJsonPath('revision', 1)
        ->assertJsonMissingPath('score')
        ->assertJsonMissingPath('passed')
        ->assertJsonMissingPath('is_correct');

    expect($item->fresh()->selectedKey())->toBe($correctKey)
        ->and($enrollment->activityLogs()->where('event', ActivityEvent::AnswerChanged)->count())->toBe(1);
});

test('answer endpoint rejects another participant question, stale revision, late answer, and answer after submit', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'duration_minutes' => 10]);
    $first = startEnrollment($scenario['session'], 'device-a');
    $second = startEnrollment($scenario['session'], 'device-b');
    actingAsParticipant($this, $first, 'device-a');

    $firstItem = $first->questions()->firstOrFail();
    $secondItem = $second->questions()->firstOrFail();
    $correctKey = $firstItem->correctOption()['key'];
    $wrongKey = collect($firstItem->snapshot['options'])->firstWhere('key', '!=', $correctKey)['key'];

    $this->postJson(route('participant.exam.answer'), [
        'question_id' => $secondItem->getKey(),
        'option_key' => 'A',
        'revision' => 1,
    ])->assertStatus(422);

    $this->postJson(route('participant.exam.answer'), [
        'question_id' => $firstItem->getKey(),
        'option_key' => $correctKey,
        'revision' => 2,
    ])->assertOk();

    $this->postJson(route('participant.exam.answer'), [
        'question_id' => $firstItem->getKey(),
        'option_key' => $wrongKey,
        'revision' => 1,
    ])->assertOk()
        ->assertJsonPath('accepted', false)
        ->assertJsonPath('stale', true)
        ->assertJsonPath('selected_option_key', $correctKey);

    Date::setTestNow('2026-12-28 10:10:00');
    $this->postJson(route('participant.exam.answer'), [
        'question_id' => $firstItem->getKey(),
        'option_key' => $wrongKey,
        'revision' => 3,
    ])->assertStatus(409)->assertJsonPath('reason', 'deadline_passed');

    Date::setTestNow('2026-12-28 10:05:00');
    $fresh = startEnrollment($scenario['session'], 'device-c');
    actingAsParticipant($this, $fresh, 'device-c');
    $freshItem = $fresh->questions()->firstOrFail();
    app(ExamSubmitter::class)->submit($fresh, 'manual');

    $this->postJson(route('participant.exam.answer'), [
        'question_id' => $freshItem->getKey(),
        'option_key' => $freshItem->correctOption()['key'],
        'revision' => 1,
    ])->assertStatus(409)->assertJsonPath('reason', 'submitted');
});

test('submit endpoint is manual or auto, respects timer, and result page shows score without pass status by default', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario([
        'question_count' => 2,
        'composition_count' => 2,
        'weight' => 2,
        'passing_grade' => 2,
        'duration_minutes' => 10,
    ]);
    $enrollment = startEnrollment($scenario['session'], 'device-a');
    actingAsParticipant($this, $enrollment, 'device-a');
    $item = $enrollment->questions()->firstOrFail();

    $this->postJson(route('participant.exam.answer'), [
        'question_id' => $item->getKey(),
        'option_key' => $item->correctOption()['key'],
        'revision' => 1,
    ])->assertOk();

    $this->postJson(route('participant.exam.submit'), ['trigger' => 'auto'])
        ->assertStatus(409)
        ->assertJsonPath('not_due', true);

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::InProgress);

    $this->postJson(route('participant.exam.submit'), ['trigger' => 'manual'])
        ->assertOk()
        ->assertJsonPath('redirect', route('participant.result', absolute: false));

    $this->get(route('participant.result'))
        ->assertOk()
        ->assertSee('Skor Total')
        ->assertSee('2,00')
        ->assertDontSee('Lulus')
        ->assertDontSee('Tidak lulus')
        ->assertDontSee('is_correct');
});

test('auto submit succeeds at deadline and logs auto submitted', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'duration_minutes' => 10]);
    $enrollment = startEnrollment($scenario['session'], 'device-a');
    actingAsParticipant($this, $enrollment, 'device-a');

    Date::setTestNow('2026-12-28 10:10:00');

    $this->postJson(route('participant.exam.submit'), ['trigger' => 'auto'])
        ->assertOk()
        ->assertJsonPath('redirect', route('participant.result', absolute: false));

    expect($enrollment->fresh()->activityLogs()->where('event', ActivityEvent::AutoSubmitted)->count())->toBe(1);
});

test('status endpoint returns timer without score and redirects when submitted', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2, 'duration_minutes' => 10]);
    $enrollment = startEnrollment($scenario['session'], 'device-a');
    actingAsParticipant($this, $enrollment, 'device-a');

    Date::setTestNow('2026-12-28 10:03:00');
    $this->getJson(route('participant.exam.status'))
        ->assertOk()
        ->assertJsonPath('remaining_seconds', 420)
        ->assertJsonPath('submitted', false)
        ->assertJsonMissingPath('score');

    app(ExamSubmitter::class)->submit($enrollment, 'manual');
    $this->getJson(route('participant.exam.status'))
        ->assertOk()
        ->assertJsonPath('submitted', true);
});
