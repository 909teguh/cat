<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use RuntimeException;

class ParticipantSessionException extends RuntimeException
{
    public function __construct(string $message = 'Sesi peserta tidak valid. Silakan login kembali.')
    {
        parent::__construct($message);
    }

    public function render(Request $request): mixed
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 409);
        }

        return redirect()->route('participant.login')->withErrors(['login' => $this->getMessage()]);
    }
}
