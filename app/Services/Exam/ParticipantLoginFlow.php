<?php

namespace App\Services\Exam;

use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class ParticipantLoginFlow
{
    public function __construct(
        private readonly ParticipantLoginService $logins,
        private readonly DeviceIdentity $devices,
    ) {}

    public function attempt(Request $request, string $nip, string $token, string $pin): Enrollment
    {
        $throttleKey = 'participant-login:'.sha1(trim($nip).'|'.$request->ip());
        $maxAttempts = (int) config('exam.login_max_attempts');

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'login' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        RateLimiter::hit($throttleKey, (int) config('exam.login_decay_seconds'));

        $existingDevice = $this->devices->current($request);
        $deviceId = $existingDevice ?? $this->devices->generate();

        try {
            $enrollment = $this->logins->attempt($nip, $token, $pin, $deviceId, $request->ip());
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'login' => (string) collect($exception->errors())->flatten()->first(),
            ]);
        }

        RateLimiter::clear($throttleKey);

        if ($existingDevice === null) {
            $this->devices->queue($deviceId);
        }

        Auth::guard('participant')->login($enrollment->participant);
        session()->regenerate();
        session()->put('participant.enrollment_id', $enrollment->getKey());
        session()->forget(['participant.onboarding.identity', 'participant.onboarding.rules']);

        return $enrollment;
    }

    public function destinationFor(Enrollment $enrollment): string
    {
        if ($enrollment->isSubmitted()) {
            return 'participant.result';
        }

        if ($enrollment->hasStarted()) {
            return 'participant.exam';
        }

        return 'participant.onboarding';
    }
}
