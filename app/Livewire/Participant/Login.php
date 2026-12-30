<?php

namespace App\Livewire\Participant;

use App\Services\Exam\ParticipantLoginFlow;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.participant')]
#[Title('Masuk Peserta')]
class Login extends Component
{
    public string $nip = '';

    public string $token = '';

    public string $pin = '';

    public function submit(ParticipantLoginFlow $flow, Request $request): mixed
    {
        $this->validate([
            'nip' => ['required', 'digits:18'],
            'token' => ['required', 'string', 'min:6', 'max:8'],
            'pin' => ['required', 'digits:6'],
        ], [
            'nip.required' => 'NIP wajib diisi.',
            'nip.digits' => 'NIP harus terdiri dari 18 digit angka.',
            'token.required' => 'Token wajib diisi.',
            'token.min' => 'Token terdiri dari 6–8 karakter.',
            'token.max' => 'Token terdiri dari 6–8 karakter.',
            'pin.required' => 'PIN sesi wajib diisi.',
            'pin.digits' => 'PIN sesi harus terdiri dari 6 digit angka.',
        ]);

        try {
            $enrollment = $flow->attempt($request, $this->nip, $this->token, $this->pin);
        } catch (ValidationException $exception) {
            $this->addError('login', (string) collect($exception->errors())->flatten()->first());

            return null;
        }

        return redirect()->route($flow->destinationFor($enrollment));
    }

    public function render(): View
    {
        return view('livewire.participant.login');
    }
}
