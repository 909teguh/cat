<?php

namespace Database\Seeders;

use App\Enums\QuestionDifficulty;
use App\Enums\SessionStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamComposition;
use App\Models\ExamSession;
use App\Models\ExamType;
use App\Models\Participant;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use App\Services\Exam\SessionActivator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@cat.local'],
            [
                'name' => 'Admin CAT',
                'password' => Hash::make('password'),
                'role' => UserRole::Admin,
                'email_verified_at' => now(),
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'pengawas@cat.local'],
            [
                'name' => 'Pengawas CAT',
                'password' => Hash::make('password'),
                'role' => UserRole::Supervisor,
                'email_verified_at' => now(),
            ],
        );

        $examType = ExamType::query()->firstOrCreate(
            ['name' => 'Ujian Pindah Masuk ASN'],
            ['settings' => config('exam.exam_type_defaults')],
        );

        $categoryNames = ['Kebangsaan', 'Integritas'];
        $categories = collect($categoryNames)->mapWithKeys(fn (string $name): array => [
            $name => Category::query()->firstOrCreate(['name' => $name]),
        ]);

        if (Question::query()->count() === 0) {
            foreach ($categories as $categoryName => $category) {
                for ($i = 1; $i <= 5; $i++) {
                    $question = Question::query()->create([
                        'category_id' => $category->getKey(),
                        'difficulty' => QuestionDifficulty::cases()[($i + 1) % 3],
                        'body' => '<p>Contoh soal '.$categoryName.' nomor '.$i.'. Manakah jawaban yang benar?</p>',
                        'is_active' => true,
                    ]);

                    foreach (['A', 'B', 'C', 'D', 'E'] as $index => $key) {
                        QuestionOption::query()->create([
                            'question_id' => $question->getKey(),
                            'body' => 'Pilihan '.$key.' untuk soal '.$categoryName.' '.$i,
                            'is_correct' => $key === 'A',
                        ]);
                    }
                }
            }
        }

        $exam = Exam::query()->firstOrCreate(
            ['name' => 'Ujian Pindah Masuk ASN Kota Padang'],
            [
                'exam_type_id' => $examType->getKey(),
                'duration_minutes' => 60,
                'passing_grade' => 4,
            ],
        );

        if ($exam->compositions()->count() === 0) {
            foreach ($categories as $category) {
                ExamComposition::query()->create([
                    'exam_id' => $exam->getKey(),
                    'category_id' => $category->getKey(),
                    'difficulty' => null,
                    'question_count' => 2,
                    'weight' => 1,
                ]);
            }
        }

        $session = ExamSession::query()->firstOrCreate(
            ['exam_id' => $exam->getKey(), 'name' => 'Sesi Contoh 1'],
            [
                'opens_at' => now()->subHour(),
                'closes_at' => now()->addDays(7),
                'pin' => '123456',
                'status' => SessionStatus::Draft,
            ],
        );

        if ($session->status === SessionStatus::Draft) {
            app(SessionActivator::class)->activate($session);
            $session->refresh();
        }

        $participants = [
            ['nip' => '199001012020011001', 'name' => 'Peserta Contoh Satu'],
            ['nip' => '199002022020012002', 'name' => 'Peserta Contoh Dua'],
        ];

        foreach ($participants as $data) {
            $participant = Participant::query()->firstOrCreate(
                ['nip' => $data['nip']],
                ['name' => $data['name']],
            );

            Enrollment::query()->firstOrCreate([
                'exam_session_id' => $session->getKey(),
                'participant_id' => $participant->getKey(),
            ]);
        }
    }
}
