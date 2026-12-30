<?php

namespace App\Filament\Pages;

use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\User;
use App\Services\Exam\DeviceResetter;
use App\Services\Exam\SessionDashboard;
use App\Services\Exam\TimeExtender;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class SessionMonitor extends Page
{
    protected string $view = 'filament.pages.session-monitor';

    protected static ?string $title = 'Dashboard Sesi';

    protected static ?string $navigationLabel = 'Dashboard sesi';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlayCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Ujian';

    protected static ?int $navigationSort = 0;

    public ?int $sessionId = null;

    public ?int $actionEnrollmentId = null;

    public string $actionType = '';

    public int $minutes = 10;

    public string $reason = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->isAdmin() || $user->isSupervisor());
    }

    public function mount(): void
    {
        $requested = request()->integer('session');
        $this->sessionId = $requested > 0 && ExamSession::query()->whereKey($requested)->exists()
            ? $requested
            : ExamSession::query()->orderByDesc('opens_at')->value('id');

        if ($this->sessionId !== null) {
            $this->sessionId = (int) $this->sessionId;
        }
    }

    public function updatedSessionId(): void
    {
        $this->closeActionModal();
    }

    public function openReset(int $enrollmentId): void
    {
        $this->resetErrorBag();
        $this->actionType = 'reset';
        $this->actionEnrollmentId = $enrollmentId;
        $this->reason = '';
    }

    public function openExtend(int $enrollmentId): void
    {
        $this->resetErrorBag();
        $this->actionType = 'extend';
        $this->actionEnrollmentId = $enrollmentId;
        $this->minutes = 10;
        $this->reason = '';
    }

    public function closeActionModal(): void
    {
        $this->reset(['actionType', 'actionEnrollmentId', 'reason', 'minutes']);
        $this->resetErrorBag();
    }

    public function confirmReset(DeviceResetter $resetter): void
    {
        $enrollment = $this->actionEnrollment();

        try {
            $resetter->reset($enrollment, $this->staffUser(), $this->reason);
        } catch (ValidationException $exception) {
            $this->addError('action', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        Notification::make()->success()->title('Perangkat peserta berhasil direset.')->send();
        $this->closeActionModal();
    }

    public function confirmExtend(TimeExtender $extender): void
    {
        $this->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:'.(int) config('exam.max_extra_minutes')],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'minutes.required' => 'Tambahan waktu wajib diisi.',
            'minutes.integer' => 'Tambahan waktu harus berupa angka menit.',
            'minutes.min' => 'Tambahan waktu minimal 1 menit.',
            'minutes.max' => 'Tambahan waktu melebihi batas maksimum.',
            'reason.required' => 'Alasan tambahan waktu wajib diisi.',
            'reason.max' => 'Alasan maksimal 500 karakter.',
        ]);

        $enrollment = $this->actionEnrollment();

        try {
            $extender->extend($enrollment, $this->minutes, $this->reason, $this->staffUser());
        } catch (ValidationException $exception) {
            $this->addError('action', (string) collect($exception->errors())->flatten()->first());

            return;
        }

        Notification::make()->success()->title('Tambahan waktu diterapkan.')->send();
        $this->closeActionModal();
    }

    public function formatRemaining(?int $seconds): string
    {
        if ($seconds === null) {
            return '-';
        }

        $safe = max(0, $seconds);
        $hours = intdiv($safe, 3600);
        $minutes = intdiv($safe % 3600, 60);
        $secs = $safe % 60;

        return sprintf('%02d:%02d:%02d', $hours, $minutes, $secs);
    }

    protected function getViewData(): array
    {
        $sessions = ExamSession::query()
            ->with('exam')
            ->orderByDesc('opens_at')
            ->get();

        $session = $this->sessionId !== null
            ? $sessions->firstWhere('id', $this->sessionId)
            : null;

        $dashboard = $session instanceof ExamSession
            ? app(SessionDashboard::class)->forSession($session)
            : null;

        $actionEnrollment = $this->actionEnrollmentId !== null
            ? Enrollment::query()->with('participant')->find($this->actionEnrollmentId)
            : null;

        return [
            'sessions' => $sessions,
            'session' => $session,
            'dashboard' => $dashboard,
            'actionEnrollment' => $actionEnrollment,
        ];
    }

    private function actionEnrollment(): Enrollment
    {
        abort_unless($this->sessionId !== null && $this->actionEnrollmentId !== null, 404);

        $enrollment = Enrollment::query()->findOrFail($this->actionEnrollmentId);

        abort_if($enrollment->exam_session_id !== $this->sessionId, 404);

        return $enrollment;
    }

    private function staffUser(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User && ($user->isAdmin() || $user->isSupervisor()), 403);

        return $user;
    }
}
