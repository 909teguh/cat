<?php

namespace App\Filament\Pages;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\User;
use App\Services\Exam\ExamResultService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ExamResults extends Page
{
    protected string $view = 'filament.pages.exam-results';

    protected static ?string $title = 'Hasil Ujian';

    protected static ?string $navigationLabel = 'Hasil ujian';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Ujian';

    protected static ?int $navigationSort = 10;

    public ?int $examId = null;

    public int $sessionId = 0;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public function mount(): void
    {
        $requestedExam = request()->integer('exam');
        $this->examId = $requestedExam > 0 && Exam::query()->whereKey($requestedExam)->exists()
            ? $requestedExam
            : Exam::query()->orderBy('name')->value('id');

        if ($this->examId !== null) {
            $this->examId = (int) $this->examId;
        }

        $requestedSession = request()->integer('session');

        if ($this->examId !== null && $requestedSession > 0
            && ExamSession::query()->whereKey($requestedSession)->where('exam_id', $this->examId)->exists()) {
            $this->sessionId = $requestedSession;
        } else {
            $this->sessionId = $this->examId !== null
                ? (int) (ExamSession::query()->where('exam_id', $this->examId)->orderByDesc('opens_at')->value('id') ?? 0)
                : 0;
        }
    }

    public function updatedExamId(): void
    {
        $this->sessionId = $this->examId !== null
            ? (int) (ExamSession::query()->where('exam_id', $this->examId)->orderByDesc('opens_at')->value('id') ?? 0)
            : 0;
    }

    public function selectAllSessions(): void
    {
        $this->sessionId = 0;
    }

    protected function getViewData(): array
    {
        $exams = Exam::query()->orderBy('name')->get();
        $exam = $this->examId !== null ? $exams->firstWhere('id', $this->examId) : null;
        $sessions = $exam instanceof Exam ? ExamSession::query()->where('exam_id', $exam->getKey())->orderByDesc('opens_at')->get() : collect();
        $result = $exam instanceof Exam
            ? app(ExamResultService::class)->forExam($exam, $this->sessionId > 0 ? $this->sessionId : null)
            : null;

        return [
            'exams' => $exams,
            'exam' => $exam,
            'sessions' => $sessions,
            'result' => $result,
        ];
    }
}
