<?php

use App\Enums\ActivityEvent;
use App\Enums\SessionStatus;
use App\Exceptions\ExamNotAvailableException;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use App\Services\Exam\DeviceResetter;
use App\Services\Exam\ExamStarter;
use App\Services\Exam\ParticipantLoginService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

afterEach(function () {
    Date::setTestNow();
});

function makeLoginEnrollment(ExamSession $session, ?Participant $participant = null): Enrollment
{
    $participant ??= Participant::factory()->create();

    return Enrollment::factory()->create([
        'exam_session_id' => $session->getKey(),
        'participant_id' => $participant->getKey(),
        'device_id' => null,
    ]);
}

test('rule 1: login requires correct NIP, token, and session PIN', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['pin' => '123456']);
    $enrollment = makeLoginEnrollment($scenario['session']);
    $service = app(ParticipantLoginService::class);

    expect(fn () => $service->attempt('999999999999999999', $enrollment->token, '123456', 'device-a'))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->attempt($enrollment->participant->nip, 'WRONG123', '123456', 'device-a'))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->attempt($enrollment->participant->nip, $enrollment->token, '000000', 'device-a'))
        ->toThrow(ValidationException::class);

    $loggedIn = $service->attempt($enrollment->participant->nip, strtolower($enrollment->token), '123456', 'device-a');

    expect($loggedIn->device_id)->toBe('device-a')
        ->and($loggedIn->fresh()->activityLogs()->where('event', ActivityEvent::Login)->count())->toBe(1);
});

test('token and PIN are encrypted at rest while token hash is stored for lookup', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['pin' => '654321']);
    $enrollment = makeLoginEnrollment($scenario['session']);
    $token = $enrollment->token;

    $raw = DB::table('enrollments')->where('id', $enrollment->getKey())->first();
    $rawPin = DB::table('exam_sessions')->where('id', $scenario['session']->getKey())->value('pin');

    expect($raw->token)->not->toBe($token)
        ->and($raw->token)->not->toContain($token)
        ->and($raw->token_hash)->toHaveLength(64)
        ->and($rawPin)->not->toContain('654321');
});

test('rule 2: login is only accepted between session open and close times', function () {
    Date::setTestNow('2026-12-28 09:00:00');
    $scenario = makeExamScenario([
        'opens_at' => now()->setTime(10, 0),
        'closes_at' => now()->setTime(12, 0),
    ]);
    $service = app(ParticipantLoginService::class);

    $before = makeLoginEnrollment($scenario['session']);
    expect(fn () => $service->attempt($before->participant->nip, $before->token, '123456', 'device-a'))
        ->toThrow(ValidationException::class);

    Date::setTestNow('2026-12-28 10:00:00');
    $atOpen = makeLoginEnrollment($scenario['session']);
    expect($service->attempt($atOpen->participant->nip, $atOpen->token, '123456', 'device-b')->device_id)->toBe('device-b');

    Date::setTestNow('2026-12-28 12:00:00');
    $atClose = makeLoginEnrollment($scenario['session']);
    expect(fn () => $service->attempt($atClose->participant->nip, $atClose->token, '123456', 'device-c'))
        ->toThrow(ValidationException::class);
});

test('rule 2: exam cannot be started after session close even if device is bound', function () {
    Date::setTestNow('2026-12-28 11:59:00');
    $scenario = makeExamScenario([
        'opens_at' => now()->setTime(10, 0),
        'closes_at' => now()->setTime(12, 0),
    ]);
    $enrollment = makeLoginEnrollment($scenario['session']);
    $enrollment->update(['device_id' => 'device-a']);

    Date::setTestNow('2026-12-28 12:00:00');

    expect(fn () => app(ExamStarter::class)->start($enrollment, 'device-a'))
        ->toThrow(ExamNotAvailableException::class);
});

test('rule 3: participant is locked to one device until supervisor resets it', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario(['pin' => '123456']);
    $enrollment = makeLoginEnrollment($scenario['session']);
    $service = app(ParticipantLoginService::class);
    $supervisor = User::factory()->supervisor()->create();
    $nip = $enrollment->participant->nip;
    $token = $enrollment->token;

    $service->attempt($nip, $token, '123456', 'device-a');

    expect(fn () => $service->attempt($nip, $token, '123456', 'device-b'))
        ->toThrow(ValidationException::class);
    expect($enrollment->fresh()->device_id)->toBe('device-a');

    app(DeviceResetter::class)->reset($enrollment, $supervisor, 'Komputer rusak');

    expect($enrollment->fresh()->device_id)->toBeNull()
        ->and($enrollment->activityLogs()->where('event', ActivityEvent::DeviceReset)->count())->toBe(1);

    $service->attempt($nip, $token, '123456', 'device-b');
    expect($enrollment->fresh()->device_id)->toBe('device-b');

    expect(fn () => $service->attempt($nip, $token, '123456', 'device-a'))
        ->toThrow(ValidationException::class);
});

test('login fails when session is not active', function () {
    Date::setTestNow('2026-12-28 10:00:00');
    $scenario = makeExamScenario();
    $scenario['session']->update(['status' => SessionStatus::Draft]);
    $enrollment = makeLoginEnrollment($scenario['session']);

    expect(fn () => app(ParticipantLoginService::class)->attempt(
        $enrollment->participant->nip,
        $enrollment->token,
        '123456',
        'device-a',
    ))->toThrow(ValidationException::class);
});
