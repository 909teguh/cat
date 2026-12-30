<?php

use App\Enums\SessionStatus;
use App\Filament\Pages\ExamResults;
use App\Filament\Pages\SessionMonitor;
use App\Filament\Pages\SessionParticipants;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Enrollments\EnrollmentResource;
use App\Filament\Resources\Exams\ExamResource;
use App\Filament\Resources\ExamSessions\ExamSessionResource;
use App\Filament\Resources\ExamTypes\ExamTypeResource;
use App\Filament\Resources\Participants\ParticipantResource;
use App\Filament\Resources\Questions\QuestionResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\ActivityLog;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\User;

test('guest is redirected from admin panel to login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

test('admin and supervisor can access admin panel', function () {
    $admin = User::factory()->admin()->create();
    $supervisor = User::factory()->supervisor()->create();

    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($supervisor)->get('/admin')->assertOk();
});

test('admin can access management resources but supervisor cannot', function () {
    $admin = User::factory()->admin()->create();
    $supervisor = User::factory()->supervisor()->create();

    $this->actingAs($admin)->get(UserResource::getUrl())->assertOk();
    $this->actingAs($admin)->get(QuestionResource::getUrl())->assertOk();

    $this->actingAs($supervisor)->get(UserResource::getUrl())->assertForbidden();
    $this->actingAs($supervisor)->get(QuestionResource::getUrl())->assertForbidden();
});

test('supervisor can view exam sessions and enrollments', function () {
    $supervisor = User::factory()->supervisor()->create();
    ExamSession::factory()->create(['status' => SessionStatus::Active]);

    $this->actingAs($supervisor)->get(ExamSessionResource::getUrl())->assertOk();
    $this->actingAs($supervisor)->get(EnrollmentResource::getUrl())->assertOk();
    $this->actingAs($supervisor)->get(ExamSessionResource::getUrl('create'))->assertForbidden();
    $this->actingAs($supervisor)->get(EnrollmentResource::getUrl('create'))->assertForbidden();
});

test('session participant management is accessed only from the exam sessions menu', function () {
    $admin = User::factory()->admin()->create();
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2]);

    expect(EnrollmentResource::shouldRegisterNavigation())->toBeFalse()
        ->and(SessionParticipants::shouldRegisterNavigation())->toBeFalse()
        ->and(ExamSessionResource::shouldRegisterNavigation())->toBeTrue();

    $this->actingAs($admin)->get(ExamSessionResource::getUrl())
        ->assertOk()
        ->assertSee('Peserta & Kartu');

    $this->actingAs($admin)->get(SessionParticipants::getUrl(['session' => $scenario['session']->getKey()]))
        ->assertOk()
        ->assertSee($scenario['session']->name)
        ->assertDontSee('Pilih sesi');
});

test('activity log page renders meta details', function () {
    $admin = User::factory()->admin()->create();
    ActivityLog::factory()->create(['meta' => ['score' => '8.00', 'passed' => true]]);

    $this->actingAs($admin)
        ->get(ActivityLogResource::getUrl())
        ->assertOk()
        ->assertSee('score')
        ->assertSee('8.00');
});

test('question import is merged into the questions menu', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin')
        ->assertOk()
        ->assertDontSee('Impor soal');

    $this->actingAs($admin)->get(QuestionResource::getUrl())
        ->assertOk()
        ->assertSee('Impor Excel');
});

test('participant import is merged into the participants menu', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin')
        ->assertOk()
        ->assertDontSee('Impor peserta');

    $this->actingAs($admin)->get(ParticipantResource::getUrl())
        ->assertOk()
        ->assertSee('Impor Excel');
});

test('admin management forms and custom pages render successfully', function () {
    $admin = User::factory()->admin()->create();
    $scenario = makeExamScenario(['question_count' => 2, 'composition_count' => 2]);
    $enrollment = Enrollment::factory()->create([
        'exam_session_id' => $scenario['session']->getKey(),
    ]);

    $urls = [
        UserResource::getUrl('create'),
        ExamTypeResource::getUrl('create'),
        CategoryResource::getUrl('create'),
        QuestionResource::getUrl('create'),
        QuestionResource::getUrl('edit', ['record' => $scenario['questions']->first()]),
        ExamResource::getUrl('create'),
        ExamResource::getUrl('edit', ['record' => $scenario['exam']]),
        ExamSessionResource::getUrl('create'),
        ExamSessionResource::getUrl('edit', ['record' => $scenario['session']]),
        ParticipantResource::getUrl('create'),
        EnrollmentResource::getUrl('create'),
        EnrollmentResource::getUrl('edit', ['record' => $enrollment]),
        ActivityLogResource::getUrl(),
        SessionMonitor::getUrl(['session' => $scenario['session']->getKey()]),
        SessionParticipants::getUrl(['session' => $scenario['session']->getKey()]),
        ExamResults::getUrl(['exam' => $scenario['exam']->getKey(), 'session' => $scenario['session']->getKey()]),
    ];

    foreach ($urls as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }
});
