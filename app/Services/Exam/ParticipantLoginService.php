<?php

namespace App\Services\Exam;

use App\Enums\ActivityEvent;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Support\TokenGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParticipantLoginService
{
    public function __construct(
        private readonly TokenGenerator $tokenGenerator,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function attempt(string $nip, string $token, string $pin, string $deviceId, ?string $ip = null): Enrollment
    {
        $nip = trim($nip);
        $pin = trim($pin);

        $participant = Participant::query()->where('nip', $nip)->first();

        if (! $participant instanceof Participant) {
            throw $this->invalidCredentials();
        }

        $enrollment = Enrollment::query()
            ->with(['examSession', 'participant'])
            ->where('participant_id', $participant->getKey())
            ->where('token_hash', $this->tokenGenerator->hashToken($token))
            ->first();

        if (! $enrollment instanceof Enrollment) {
            throw $this->invalidCredentials();
        }

        $session = $enrollment->examSession;

        if (! hash_equals((string) $session->pin, $pin)) {
            throw $this->invalidCredentials();
        }

        $this->assertSessionAcceptsLogin($session);

        if ($enrollment->device_id !== null && ! hash_equals($enrollment->device_id, $deviceId)) {
            throw ValidationException::withMessages([
                'login' => 'Akun ini terkunci pada perangkat lain. Hubungi pengawas untuk reset perangkat.',
            ]);
        }

        return DB::transaction(function () use ($enrollment, $deviceId, $ip): Enrollment {
            $locked = Enrollment::query()
                ->with(['examSession', 'participant'])
                ->whereKey($enrollment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertSessionAcceptsLogin($locked->examSession);

            if ($locked->device_id !== null && ! hash_equals($locked->device_id, $deviceId)) {
                throw ValidationException::withMessages([
                    'login' => 'Akun ini terkunci pada perangkat lain. Hubungi pengawas untuk reset perangkat.',
                ]);
            }

            if ($locked->device_id === null) {
                $locked->forceFill(['device_id' => $deviceId])->save();
            }

            $this->activityLogger->log($locked, ActivityEvent::Login, array_filter([
                'ip' => $ip,
            ]));

            return $locked;
        });
    }

    private function assertSessionAcceptsLogin(ExamSession $session): void
    {
        if (! $session->isActive()) {
            throw ValidationException::withMessages([
                'login' => 'Sesi ujian belum diaktifkan oleh pengawas.',
            ]);
        }

        if (now()->lessThan($session->opens_at)) {
            throw ValidationException::withMessages([
                'login' => 'Sesi ujian belum dibuka.',
            ]);
        }

        if (! $session->isWithinSchedule()) {
            throw ValidationException::withMessages([
                'login' => 'Sesi ujian sudah ditutup.',
            ]);
        }
    }

    private function invalidCredentials(): ValidationException
    {
        return ValidationException::withMessages([
            'login' => 'NIP, token, atau PIN sesi tidak sesuai.',
        ]);
    }
}
