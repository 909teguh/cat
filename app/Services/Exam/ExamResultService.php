<?php

namespace App\Services\Exam;

use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamSession;
use Illuminate\Support\Collection;

class ExamResultService
{
    public function __construct(
        private readonly ScoreCalculator $scoreCalculator,
    ) {}

    /**
     * @return array{categories: array<int, array{id: int, name: string}>, rows: array<int, array<string, mixed>>, total_enrolled: int, submitted: int}
     */
    public function forSession(ExamSession $session): array
    {
        $session->loadMissing(['exam', 'enrollments']);

        $enrollments = Enrollment::query()
            ->with(['participant', 'examSession.exam'])
            ->where('exam_session_id', $session->getKey())
            ->whereNotNull('submitted_at')
            ->get();

        $result = $this->build($enrollments);
        $result['total_enrolled'] = $session->enrollments->count();
        $result['submitted'] = $enrollments->count();

        return $result;
    }

    /**
     * @return array{categories: array<int, array{id: int, name: string}>, rows: array<int, array<string, mixed>>, total_enrolled: int, submitted: int}
     */
    public function forExam(Exam $exam, ?int $sessionId = null): array
    {
        $sessionQuery = function ($query) use ($exam, $sessionId): void {
            $query->where('exam_id', $exam->getKey());

            if ($sessionId !== null) {
                $query->whereKey($sessionId);
            }
        };

        $enrollments = Enrollment::query()
            ->with(['participant', 'examSession.exam'])
            ->whereHas('examSession', $sessionQuery)
            ->whereNotNull('submitted_at')
            ->get();

        $totalEnrolled = Enrollment::query()
            ->whereHas('examSession', $sessionQuery)
            ->count();

        $result = $this->build($enrollments);
        $result['total_enrolled'] = $totalEnrolled;
        $result['submitted'] = $enrollments->count();

        return $result;
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array{categories: array<int, array{id: int, name: string}>, rows: array<int, array<string, mixed>>, total_enrolled: int, submitted: int}
     */
    private function build(Collection $enrollments): array
    {
        $categories = [];

        foreach ($enrollments as $enrollment) {
            foreach ($enrollment->category_scores ?? [] as $category) {
                $categoryId = (int) ($category['category_id'] ?? 0);
                $categories[$categoryId] ??= [
                    'id' => $categoryId,
                    'name' => (string) ($category['category_name'] ?? 'Tanpa kategori'),
                ];
            }
        }

        usort($categories, fn (array $a, array $b): int => [$a['name'], $a['id']] <=> [$b['name'], $b['id']]);

        $rows = $enrollments->map(function (Enrollment $enrollment) use ($categories): array {
            $categoryCents = [];

            foreach ($enrollment->category_scores ?? [] as $category) {
                $categoryId = (int) ($category['category_id'] ?? 0);
                $categoryCents[$categoryId] = ($categoryCents[$categoryId] ?? 0)
                    + $this->scoreCalculator->toCents($category['score'] ?? 0);
            }

            return [
                'enrollment_id' => $enrollment->getKey(),
                'nip' => $enrollment->participant->nip,
                'name' => $enrollment->participant->name,
                'session_id' => $enrollment->exam_session_id,
                'session_name' => $enrollment->examSession->name,
                'score' => (string) $enrollment->score,
                'score_cents' => $this->scoreCalculator->toCents($enrollment->score),
                'category_cents' => $categoryCents,
                'category_scores' => collect($categories)->mapWithKeys(fn (array $category): array => [
                    $category['id'] => $this->scoreCalculator->fromCents($categoryCents[$category['id']] ?? 0),
                ])->all(),
                'passed' => (bool) $enrollment->passed,
                'submitted_at' => $enrollment->submitted_at,
                'extra_minutes' => $enrollment->extra_minutes,
            ];
        })->sort(function (array $a, array $b): int {
            return [
                $b['score_cents'],
                $a['submitted_at']?->getTimestamp() ?? PHP_INT_MAX,
                $a['nip'],
            ] <=> [
                $a['score_cents'],
                $b['submitted_at']?->getTimestamp() ?? PHP_INT_MAX,
                $b['nip'],
            ];
        })->values()->map(function (array $row, int $index): array {
            $row['rank'] = $index + 1;

            return $row;
        })->all();

        return [
            'categories' => $categories,
            'rows' => $rows,
            'total_enrolled' => $enrollments->count(),
            'submitted' => $enrollments->count(),
        ];
    }
}
