<?php

namespace App\Livewire\Participant;

use App\Exceptions\ExamNotAvailableException;
use App\Services\Exam\CurrentEnrollment;
use App\Services\Exam\DeviceIdentity;
use App\Services\Exam\ExamStarter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.participant')]
#[Title('Persiapan Ujian')]
class Onboarding extends Component
{
    public int $step = 1;

    public bool $identityConfirmed = false;

    public string $simulationChoice = '';

    public function mount(): void
    {
        $this->step = $this->restoreStep();
    }

    public function confirmIdentity(): void
    {
        if (! $this->identityConfirmed) {
            $this->addError('identity', 'Centang pernyataan bahwa data diri Anda sudah benar.');

            return;
        }

        session()->put('participant.onboarding.identity', true);
        $this->resetErrorBag();
        $this->step = 2;
    }

    public function completeRules(): void
    {
        $this->validate([
            'simulationChoice' => ['required', 'in:A,B,C,D,E'],
        ], [
            'simulationChoice.required' => 'Pilih satu jawaban pada simulasi sebelum melanjutkan.',
            'simulationChoice.in' => 'Pilihan simulasi tidak valid.',
        ]);

        session()->put('participant.onboarding.rules', true);
        $this->resetErrorBag();
        $this->step = 3;
    }

    public function start(CurrentEnrollment $currentEnrollment, DeviceIdentity $deviceIdentity, ExamStarter $starter, Request $request): mixed
    {
        if (! session()->get('participant.onboarding.identity', false) || ! session()->get('participant.onboarding.rules', false)) {
            $this->step = $this->restoreStep();
            $this->addError('exam', 'Selesaikan konfirmasi data diri, tata tertib, dan simulasi terlebih dahulu.');

            return null;
        }

        $enrollment = $currentEnrollment->resolve();
        $deviceId = $deviceIdentity->current($request);

        if ($deviceId === null) {
            $this->addError('exam', 'Identitas perangkat tidak ditemukan. Silakan login kembali.');

            return null;
        }

        try {
            $starter->start($enrollment, $deviceId);
        } catch (ValidationException $exception) {
            $this->addError('exam', (string) collect($exception->errors())->flatten()->first());

            return null;
        } catch (ExamNotAvailableException $exception) {
            $this->addError('exam', $exception->getMessage());

            return null;
        }

        session()->forget(['participant.onboarding.identity', 'participant.onboarding.rules']);

        return redirect()->route('participant.exam');
    }

    public function render(): View
    {
        $enrollment = app(CurrentEnrollment::class)->resolve();
        $enrollment->loadMissing(['examSession.exam', 'participant']);

        return view('livewire.participant.onboarding', [
            'enrollment' => $enrollment,
        ]);
    }

    private function restoreStep(): int
    {
        if (session()->get('participant.onboarding.rules', false)) {
            return 3;
        }

        if (session()->get('participant.onboarding.identity', false)) {
            return 2;
        }

        return 1;
    }
}
