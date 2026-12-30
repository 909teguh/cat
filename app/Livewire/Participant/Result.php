<?php

namespace App\Livewire\Participant;

use App\Services\Exam\CurrentEnrollment;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.participant')]
#[Title('Hasil Ujian')]
class Result extends Component
{
    public function render(): View
    {
        $enrollment = app(CurrentEnrollment::class)->resolve();
        $enrollment->loadMissing(['examSession.exam', 'participant']);

        $snapshot = $enrollment->exam_snapshot ?? [];
        $showPassStatus = (bool) ($snapshot['show_pass_status_to_participant'] ?? config('exam.exam_type_defaults.show_pass_status_to_participant'));

        return view('livewire.participant.result', [
            'enrollment' => $enrollment,
            'showPassStatus' => $showPassStatus,
        ]);
    }
}
