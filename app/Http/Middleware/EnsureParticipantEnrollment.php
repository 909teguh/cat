<?php

namespace App\Http\Middleware;

use App\Exceptions\ParticipantSessionException;
use App\Models\Enrollment;
use App\Services\Exam\CurrentEnrollment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureParticipantEnrollment
{
    public function __construct(
        private readonly CurrentEnrollment $currentEnrollment,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $stage = 'any'): Response
    {
        try {
            $enrollment = $this->currentEnrollment->resolve();
        } catch (ParticipantSessionException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            return redirect()->route('participant.login')->withErrors(['login' => $exception->getMessage()]);
        }

        $redirectRoute = $this->redirectRouteForStage($enrollment, $stage);

        if ($redirectRoute !== null) {
            return redirect()->route($redirectRoute);
        }

        $request->attributes->set('current_enrollment', $enrollment);

        return $next($request);
    }

    private function redirectRouteForStage(Enrollment $enrollment, string $stage): ?string
    {
        return match ($stage) {
            'onboarding' => $enrollment->isSubmitted()
                ? 'participant.result'
                : ($enrollment->hasStarted() ? 'participant.exam' : null),
            'exam' => ! $enrollment->hasStarted()
                ? 'participant.onboarding'
                : ($enrollment->isSubmitted() ? 'participant.result' : null),
            'result' => ! $enrollment->isSubmitted()
                ? ($enrollment->hasStarted() ? 'participant.exam' : 'participant.onboarding')
                : null,
            default => null,
        };
    }
}
