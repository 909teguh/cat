<?php

namespace Database\Seeders;

use App\Enums\QuestionDifficulty;
use App\Enums\SessionStatus;
use App\Models\Category;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamComposition;
use App\Models\ExamSession;
use App\Models\ExamType;
use App\Models\Participant;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Services\Exam\ExamStarter;
use App\Services\Exam\SessionActivator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class LoadTestSeeder extends Seeder
{
    public function run(): void
    {
        $examType = ExamType::query()->firstOrCreate(
            ['name' => 'Uji Beban'],
            ['settings' => config('exam.exam_type_defaults')],
        );

        $category = Category::query()->firstOrCreate(['name' => 'Beban Uji']);

        if (Question::query()->where('category_id', $category->getKey())->count() < 20) {
            for ($i = 1; $i <= 25; $i++) {
                $question = Question::query()->create([
                    'category_id' => $category->getKey(),
                    'difficulty' => QuestionDifficulty::Medium,
                    'body' => '<p>Soal uji beban nomor '.$i.'. Pilih satu jawaban yang benar.</p>',
                    'is_active' => true,
                ]);

                foreach (['A', 'B', 'C', 'D', 'E'] as $key) {
                    QuestionOption::query()->create([
                        'question_id' => $question->getKey(),
                        'body' => 'Opsi '.$key.' untuk soal beban '.$i,
                        'is_correct' => $key === 'A',
                    ]);
                }
            }
        }

        $exam = Exam::query()->firstOrCreate(
            ['name' => 'Ujian Uji Beban 100 Peserta'],
            [
                'exam_type_id' => $examType->getKey(),
                'duration_minutes' => 120,
                'passing_grade' => 10,
            ],
        );

        if ($exam->compositions()->count() === 0) {
            ExamComposition::query()->create([
                'exam_id' => $exam->getKey(),
                'category_id' => $category->getKey(),
                'difficulty' => null,
                'question_count' => 20,
                'weight' => 1,
            ]);
        }

        ExamSession::query()
            ->where('exam_id', $exam->getKey())
            ->where('name', 'Sesi Uji Beban 100')
            ->get()
            ->each
            ->delete();

        $session = ExamSession::query()->create([
            'exam_id' => $exam->getKey(),
            'name' => 'Sesi Uji Beban 100',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(),
            'pin' => '112233',
            'status' => SessionStatus::Draft,
        ]);

        $session = app(SessionActivator::class)->activate($session);
        $participants = [];

        for ($i = 1; $i <= 100; $i++) {
            $nip = sprintf('990000000000000%03d', $i);
            $participant = Participant::query()->firstOrCreate(
                ['nip' => $nip],
                ['name' => sprintf('Peserta Beban %03d', $i)],
            );

            $enrollment = Enrollment::query()->create([
                'exam_session_id' => $session->getKey(),
                'participant_id' => $participant->getKey(),
                'device_id' => 'seed-device-'.$i,
            ]);

            $enrollment = app(ExamStarter::class)->start($enrollment, 'seed-device-'.$i);

            // Device binding happens again on real login during the load test.
            $enrollment->forceFill(['device_id' => null])->save();

            $participants[] = [
                'nip' => $nip,
                'name' => $participant->name,
                'token' => $enrollment->token,
                'question_count' => $enrollment->questions()->count(),
            ];
        }

        $manifestPath = storage_path('app/load-test-manifest.json');

        File::ensureDirectoryExists(dirname($manifestPath));

        File::put($manifestPath, json_encode([
            'session_id' => $session->getKey(),
            'session_name' => $session->name,
            'pin' => '112233',
            'participants' => $participants,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $this->command?->info('Load test manifest created at '.$manifestPath);
    }
}
