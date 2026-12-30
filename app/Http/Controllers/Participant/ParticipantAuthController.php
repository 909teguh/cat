<?php

namespace App\Http\Controllers\Participant;

use App\Http\Controllers\Controller;
use App\Services\Exam\ParticipantLoginFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ParticipantAuthController extends Controller
{
    public function login(Request $request, ParticipantLoginFlow $flow): RedirectResponse
    {
        $data = $request->validate([
            'nip' => ['required', 'digits:18'],
            'token' => ['required', 'string', 'min:6', 'max:8'],
            'pin' => ['required', 'digits:6'],
        ]);

        $enrollment = $flow->attempt($request, $data['nip'], $data['token'], $data['pin']);

        return redirect()->route($flow->destinationFor($enrollment));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('participant')->logout();
        $request->session()->forget('participant.enrollment_id');
        $request->session()->regenerateToken();

        return redirect()->route('participant.login')->with('status', 'Anda telah keluar.');
    }
}
