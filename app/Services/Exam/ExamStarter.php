<?php

namespace App\Services\Exam;

use App\Enums\ActivityEvent;
use App\Enums\EnrollmentStatus;
use App\Exceptions\ExamNotAvailableException;
use App\Exceptions\InsufficientQuestionStockException;
use App\Models\Enrollment;
use App\Models\EnrollmentQuestion;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Support\Randomizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ExamStarter
{
    public function __construct(
        private readonly QuestionPool $questionPool,
        private readonly QuestionAllocator $questionAllocator,
        private readonly DeadlineCalculator $deadlineCalculator,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function start(Enrollment $enrollment, string $deviceId): Enrollment
    {
        return DB::transaction(function () use ($enrollment, $deviceId): Enrollment {
            $locked = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->started_at !== null) {
                return $locked->refresh()->load(['examSession.exam', 'participant', 'questions']);
            }

            if ($locked->isSubmitted()) {
                throw new ExamNotAvailableException('Ujian sudah disubmit.');
            }

            if (! $locked->isDeviceBoundTo($deviceId)) {
                throw new ExamNotAvailableException('Perangkat tidak sesuai dengan data peserta.');
            }

            $session = ExamSession::query()->findOrFail($locked->exam_session_id);

            if (! $session->acceptsLogin()) {
                throw new ExamNotAvailableException('Sesi ujian sedang tidak menerima peserta.');
            }

            $exam = Exam::query()
                ->with(['compositions.category', 'examType'])
                ->findOrFail($session->exam_id);

            try {
                $allocated = $this->questionAllocator->allocate(
                    $exam->compositions,
                    $this->questionPool->forExam($exam),
                );
            } catch (InsufficientQuestionStockException $exception) {
                throw ValidationException::withMessages([
                    'exam' => $exception->getMessage().' Hubungi pengawas.',
                ]);
            }

            $settings = $exam->examType->typedSettings();
            $startedAt = now();
            $deadline = $this->deadlineCalculator->initial($startedAt, $session, $exam, $settings);

            $locked->forceFill([
                'started_at' => $startedAt,
                'deadline_at' => $deadline,
                'status' => EnrollmentStatus::InProgress,
                'exam_snapshot' => [
                    'exam_id' => $exam->getKey(),
                    'exam_name' => $exam->name,
                    'duration_minutes' => $exam->duration_minutes,
                    'passing_grade' => (string) $exam->passing_grade,
                    'late_full_duration' => $settings->lateFullDuration,
                    'incorrect_score' => $settings->incorrectScore,
                    'unanswered_score' => $settings->unansweredScore,
                    'show_pass_status_to_participant' => $settings->showPassStatusToParticipant,
                ],
            ])->save();

            $position = 1;

            foreach (Randomizer::shuffle(collect($allocated)) as $item) {
                $question = $item['question'];
                $composition = $item['composition'];
                $options = Randomizer::shuffle($question->options->values())->values();

                $snapshotOptions = [];

                foreach ($options as $index => $option) {
                    $snapshotOptions[] = [
                        'key' => chr(65 + $index),
                        'bank_option_id' => $option->getKey(),
                        'body' => $option->body,
                        'is_correct' => $option->is_correct,
                    ];
                }

                EnrollmentQuestion::query()->create([
                    'enrollment_id' => $locked->getKey(),
                    'question_id' => $question->getKey(),
                    'position' => $position++,
                    'snapshot' => [
                        'question_id' => $question->getKey(),
                        'category' => [
                            'id' => $question->category_id,
                            'name' => $item['composition']->category->name,
                        ],
                        'difficulty' => $question->difficulty->value,
                        'body' => $question->body,
                        'image_path' => $this->freezeImage($question->image_path, $locked),
                        'weight' => (string) $composition->weight,
                        'options' => $snapshotOptions,
                    ],
                    'selected_option_id' => null,
                    'is_flagged' => false,
                    'revision' => 0,
                    'answered_at' => null,
                ]);
            }

            $this->activityLogger->log($locked, ActivityEvent::Start, [
                'question_count' => count($allocated),
            ]);

            return $locked->refresh()->load(['examSession.exam', 'participant', 'questions']);
        });
    }

    private function freezeImage(?string $sourcePath, Enrollment $enrollment): ?string
    {
        if (blank($sourcePath)) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($sourcePath)) {
            return $sourcePath;
        }

        $targetPath = 'exam-snapshots/'.$enrollment->getKey().'/'.basename($sourcePath);

        if (! $disk->exists($targetPath)) {
            $disk->copy($sourcePath, $targetPath);
        }

        return $targetPath;
    }
}
