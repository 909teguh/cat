<?php

namespace App\Console\Commands;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Services\Exam\ExamSubmitter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('exams:auto-submit')]
#[Description('Submit otomatis peserta ujian yang batas waktunya sudah habis')]
class AutoSubmitExpiredEnrollments extends Command
{
    public function handle(ExamSubmitter $submitter): int
    {
        $processed = 0;

        Enrollment::query()
            ->where('status', EnrollmentStatus::InProgress)
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($enrollments) use ($submitter, &$processed): void {
                foreach ($enrollments as $enrollment) {
                    $submitter->submit($enrollment, 'auto');
                    $processed++;
                }
            });

        $this->info("Auto-submit selesai. {$processed} peserta diproses.");

        return self::SUCCESS;
    }
}
