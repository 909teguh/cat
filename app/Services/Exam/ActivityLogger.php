<?php

namespace App\Services\Exam;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\Enrollment;
use App\Models\User;

class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function log(
        Enrollment $enrollment,
        ActivityEvent $event,
        array $meta = [],
        ?User $user = null,
    ): ActivityLog {
        return ActivityLog::query()->create([
            'enrollment_id' => $enrollment->getKey(),
            'user_id' => $user?->getKey(),
            'event' => $event,
            'meta' => $meta === [] ? null : $meta,
            'created_at' => now(),
        ]);
    }
}
