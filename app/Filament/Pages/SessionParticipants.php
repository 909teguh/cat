<?php

namespace App\Filament\Pages;

use App\Enums\SessionStatus;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SessionParticipants extends Page
{
    protected string $view = 'filament.pages.session-participants';

    protected static ?string $title = 'Peserta Sesi & Kartu';

    protected static bool $shouldRegisterNavigation = false;

    public ?int $sessionId = null;

    public string $participantFilter = '';

    public int $availablePage = 1;

    public int $enrolledPage = 1;

    public int $perPage = 10;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public function mount(): void
    {
        $requested = request()->integer('session');

        $this->sessionId = $requested > 0 && ExamSession::query()->whereKey($requested)->exists()
            ? $requested
            : null;
    }

    public function updatedParticipantFilter(): void
    {
        $this->availablePage = 1;
    }

    public function previousAvailablePage(): void
    {
        $this->availablePage = max(1, $this->availablePage - 1);
    }

    public function nextAvailablePage(): void
    {
        $this->availablePage++;
    }

    public function previousEnrolledPage(): void
    {
        $this->enrolledPage = max(1, $this->enrolledPage - 1);
    }

    public function nextEnrolledPage(): void
    {
        $this->enrolledPage++;
    }

    public function addParticipant(int $participantId): void
    {
        $session = $this->sessionId !== null ? ExamSession::query()->find($this->sessionId) : null;

        if (! $session instanceof ExamSession) {
            $this->addError('participants', 'Sesi tidak ditemukan. Pilih sesi dari menu Sesi ujian.');

            return;
        }

        if ($session->status === SessionStatus::Closed) {
            $this->addError('participants', 'Sesi sudah ditutup. Peserta tidak dapat ditambahkan.');

            return;
        }

        $participant = Participant::query()->find($participantId);

        if (! $participant instanceof Participant) {
            $this->addError('participants', 'Peserta tidak ditemukan.');

            return;
        }

        $enrollment = Enrollment::query()->firstOrCreate([
            'exam_session_id' => $session->getKey(),
            'participant_id' => $participant->getKey(),
        ]);

        if (! $enrollment->wasRecentlyCreated) {
            $this->addError('participants', 'Peserta sudah terdaftar pada sesi ini.');

            return;
        }

        $this->resetErrorBag('participants');

        Notification::make()
            ->success()
            ->title('Peserta ditambahkan ke sesi.')
            ->body($participant->name)
            ->send();
    }

    protected function getViewData(): array
    {
        $session = $this->sessionId !== null
            ? ExamSession::query()->with('exam')->find($this->sessionId)
            : null;

        $enrollments = $session instanceof ExamSession
            ? Enrollment::query()
                ->with('participant')
                ->where('exam_session_id', $session->getKey())
                ->get()
                ->sortBy(fn (Enrollment $enrollment): string => $enrollment->participant->name)
                ->values()
            : collect();

        $filter = trim($this->participantFilter);

        $availableParticipants = $session instanceof ExamSession
            ? Participant::query()
                ->whereDoesntHave('enrollments', fn (Builder $query) => $query->where('exam_session_id', $session->getKey()))
                ->when($filter !== '', function (Builder $query) use ($filter): void {
                    $query->where(function (Builder $query) use ($filter): void {
                        $query->where('nip', 'like', "%{$filter}%")
                            ->orWhere('name', 'like', "%{$filter}%");
                    });
                })
                ->orderBy('name')
                ->get()
            : collect();

        return [
            'session' => $session,
            'enrollments' => $this->paginateCollection($enrollments, $this->enrolledPage),
            'availableParticipants' => $this->paginateCollection($availableParticipants, $this->availablePage),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $items
     * @return LengthAwarePaginator<int, mixed>
     */
    private function paginateCollection(Collection $items, int $page): LengthAwarePaginator
    {
        $lastPage = max((int) ceil($items->count() / $this->perPage), 1);
        $page = min(max($page, 1), $lastPage);

        return new LengthAwarePaginator(
            $items->forPage($page, $this->perPage)->values(),
            $items->count(),
            $this->perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );
    }
}
