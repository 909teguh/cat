<?php

namespace App\Services\Exam;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class DeviceIdentity
{
    public function current(Request $request): ?string
    {
        $value = $request->cookie((string) config('exam.device_cookie'));

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function generate(): string
    {
        return (string) Str::uuid();
    }

    public function queue(string $deviceId): void
    {
        Cookie::queue(
            (string) config('exam.device_cookie'),
            $deviceId,
            (int) config('exam.device_cookie_minutes'),
        );
    }
}
