<?php

namespace App\Livewire\Participant;

use App\Services\Exam\CurrentEnrollment;
use App\Services\Exam\ExamPayloadBuilder;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.participant')]
#[Title('Ujian')]
class ExamRoom extends Component
{
    public function render(): View
    {
        $enrollment = app(CurrentEnrollment::class)->resolve();
        $enrollment->loadMissing(['examSession.exam', 'participant']);

        return view('livewire.participant.exam', [
            'enrollment' => $enrollment,
            'payload' => app(ExamPayloadBuilder::class)->forEnrollment($enrollment),
        ]);
    }
}
