<?php

namespace App\Services\Exam;

use App\Enums\EnrollmentStatus;
use App\Enums\SessionStatus;
use App\Exceptions\InsufficientQuestionStockException;
use App\Models\Exam;
use App\Models\ExamSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SessionActivator
{
    public function __construct(
        private readonly QuestionPool $questionPool,
        private readonly QuestionAllocator $questionAllocator,
    ) {}

    public function activate(ExamSession $session): ExamSession
    {
        $session = DB::transaction(function () use ($session): ExamSession {
            $locked = ExamSession::query()->whereKey($session->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === SessionStatus::Active) {
                return $locked;
            }

            if ($locked->status === SessionStatus::Closed) {
                throw ValidationException::withMessages([
                    'status' => 'Sesi yang sudah ditutup tidak dapat diaktifkan kembali.',
                ]);
            }

            $exam = Exam::query()
                ->with(['compositions.category', 'examType'])
                ->findOrFail($locked->exam_id);

            try {
                $this->questionAllocator->allocate(
                    $exam->compositions,
                    $this->questionPool->forExam($exam),
                );
            } catch (InsufficientQuestionStockException $exception) {
                throw ValidationException::withMessages([
                    'status' => $exception->getMessage(),
                ]);
            }

            $locked->update(['status' => SessionStatus::Active]);

            return $locked->refresh();
        });

        return $session;
    }

    public function close(ExamSession $session): ExamSession
    {
        return DB::transaction(function () use ($session): ExamSession {
            $locked = ExamSession::query()->whereKey($session->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === SessionStatus::Closed) {
                return $locked;
            }

            $hasActiveParticipants = $locked->enrollments()
                ->where('status', EnrollmentStatus::InProgress)
                ->exists();

            if ($hasActiveParticipants) {
                throw ValidationException::withMessages([
                    'status' => 'Sesi tidak dapat ditutup karena masih ada peserta yang mengerjakan.',
                ]);
            }

            $locked->update(['status' => SessionStatus::Closed]);

            return $locked->refresh();
        });
    }
}
