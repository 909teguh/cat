<?php

use App\Http\Controllers\DownloadController;
use App\Http\Controllers\Participant\ExamAnswerController;
use App\Http\Controllers\Participant\ExamAttemptController;
use App\Http\Controllers\Participant\ParticipantAuthController;
use App\Livewire\Participant\ExamRoom;
use App\Livewire\Participant\Login;
use App\Livewire\Participant\Onboarding;
use App\Livewire\Participant\Result;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

Route::prefix('peserta')->name('participant.')->group(function () {
    Route::get('login', Login::class)->name('login');
    Route::post('login', [ParticipantAuthController::class, 'login'])->name('login.submit');
    Route::post('logout', [ParticipantAuthController::class, 'logout'])
        ->middleware('auth:participant')
        ->name('logout');

    Route::middleware(['auth:participant', 'participant.enrollment:onboarding'])
        ->get('/', Onboarding::class)
        ->name('onboarding');

    Route::middleware(['auth:participant', 'participant.enrollment:exam'])
        ->get('ujian', ExamRoom::class)
        ->name('exam');

    Route::middleware(['auth:participant', 'participant.enrollment:result'])
        ->get('hasil', Result::class)
        ->name('result');

    Route::middleware(['auth:participant', 'participant.enrollment:any', 'throttle:240,1'])
        ->prefix('ujian')
        ->name('exam.')
        ->group(function () {
            Route::post('jawaban', [ExamAnswerController::class, 'answer'])->name('answer');
            Route::post('ragu', [ExamAnswerController::class, 'flag'])->name('flag');
            Route::post('log', [ExamAnswerController::class, 'log'])->name('log');
            Route::get('status', [ExamAnswerController::class, 'status'])->name('status');
            Route::post('submit', [ExamAttemptController::class, 'submit'])->name('submit');
        });
});

Route::middleware(['auth'])->prefix('admin/downloads')->name('admin.downloads.')->group(function () {
    Route::get('participant-template', [DownloadController::class, 'participantTemplate'])->name('participant-template');
    Route::get('question-template', [DownloadController::class, 'questionTemplate'])->name('question-template');
    Route::get('results', [DownloadController::class, 'results'])->name('results');
    Route::get('berita-acara', [DownloadController::class, 'beritaAcara'])->name('berita-acara');
    Route::get('session-cards', [DownloadController::class, 'sessionCards'])->name('session-cards');
});
