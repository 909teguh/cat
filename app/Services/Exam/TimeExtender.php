<?php

namespace App\Services\Exam;

use App\Enums\ActivityEvent;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TimeExtender
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function extend(Enrollment $enrollment, int $minutes, string $reason, User $user): Enrollment
    {
        $reason = trim($reason);
        $maxMinutes = (int) config('exam.max_extra_minutes');

        if ($minutes < 1 || $minutes > $maxMinutes) {
            throw ValidationException::withMessages([
                'minutes' => "Tambahan waktu harus antara 1 dan {$maxMinutes} menit.",
            ]);
        }

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan tambahan waktu wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($enrollment, $minutes, $reason, $user): Enrollment {
            $locked = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isSubmitted()) {
                throw ValidationException::withMessages([
                    'minutes' => 'Peserta sudah menyelesaikan ujian.',
                ]);
            }

            if ($locked->deadline_at === null) {
                throw ValidationException::withMessages([
                    'minutes' => 'Peserta belum memulai ujian.',
                ]);
            }

            $newDeadline = $locked->deadline_at->addMinutes($minutes);

            $locked->forceFill([
                'deadline_at' => $newDeadline,
                'extra_minutes' => $locked->extra_minutes + $minutes,
            ])->save();

            $this->activityLogger->log($locked, ActivityEvent::TimeAdded, [
                'minutes' => $minutes,
                'reason' => $reason,
                'deadline_at' => $newDeadline->toIso8601String(),
            ], $user);

            return $locked->refresh();
        });
    }
}
