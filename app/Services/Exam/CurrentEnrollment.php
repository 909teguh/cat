<?php

namespace App\Services\Exam;

use App\Exceptions\ParticipantSessionException;
use App\Models\Enrollment;
use Illuminate\Support\Facades\Auth;

class CurrentEnrollment
{
    public function __construct(
        private readonly DeviceIdentity $deviceIdentity,
    ) {}

    public function resolve(): Enrollment
    {
        $participantId = Auth::guard('participant')->id();
        $enrollmentId = session('participant.enrollment_id');

        if ($participantId === null || $enrollmentId === null) {
            throw new ParticipantSessionException;
        }

        $enrollment = Enrollment::query()
            ->with(['examSession.exam.examType', 'participant'])
            ->whereKey($enrollmentId)
            ->where('participant_id', $participantId)
            ->first();

        $deviceId = $this->deviceIdentity->current(request());

        if (! $enrollment instanceof Enrollment || ! $enrollment->isDeviceBoundTo($deviceId)) {
            Auth::guard('participant')->logout();
            session()->forget('participant.enrollment_id');

            throw new ParticipantSessionException('Sesi perangkat berakhir. Silakan login kembali atau hubungi pengawas.');
        }

        return $enrollment;
    }
}
