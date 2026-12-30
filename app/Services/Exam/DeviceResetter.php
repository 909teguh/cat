<?php

namespace App\Services\Exam;

use App\Enums\ActivityEvent;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeviceResetter
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function reset(Enrollment $enrollment, User $user, ?string $reason = null): Enrollment
    {
        return DB::transaction(function () use ($enrollment, $user, $reason): Enrollment {
            $locked = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isSubmitted()) {
                throw ValidationException::withMessages([
                    'device' => 'Peserta sudah menyelesaikan ujian.',
                ]);
            }

            if ($locked->device_id === null) {
                return $locked;
            }

            $previousDevice = $locked->device_id;
            $locked->forceFill(['device_id' => null])->save();

            $this->activityLogger->log($locked, ActivityEvent::DeviceReset, array_filter([
                'previous_device_id' => $previousDevice,
                'reason' => filled($reason) ? trim((string) $reason) : null,
            ]), $user);

            return $locked->refresh();
        });
    }
}
