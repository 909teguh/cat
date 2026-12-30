<?php

namespace App\Services\Exam;

use App\Models\Enrollment;
use App\Models\EnrollmentQuestion;

class ScoreCalculator
{
    /**
     * @param  iterable<int, EnrollmentQuestion>  $questions
     * @param  array<string, mixed>|null  $snapshot
     * @return array{score: string, score_cents: int, category_scores: array<int, array{category_id: int, category_name: string, score: string}>, passed: bool}
     */
    public function calculate(Enrollment $enrollment, iterable $questions, ?array $snapshot = null): array
    {
        $snapshot ??= $enrollment->exam_snapshot ?? [];
        $incorrectCents = $this->toCents($snapshot['incorrect_score'] ?? 0);
        $unansweredCents = $this->toCents($snapshot['unanswered_score'] ?? 0);
        $passingGradeCents = $this->toCents($snapshot['passing_grade'] ?? 0);

        $categoryTotals = [];
        $totalCents = 0;

        foreach ($questions as $question) {
            $itemSnapshot = $question->snapshot ?? [];
            $category = $itemSnapshot['category'] ?? [];
            $categoryId = (int) ($category['id'] ?? 0);
            $categoryName = (string) ($category['name'] ?? 'Tanpa kategori');

            if (! isset($categoryTotals[$categoryId])) {
                $categoryTotals[$categoryId] = [
                    'category_id' => $categoryId,
                    'category_name' => $categoryName,
                    'score_cents' => 0,
                ];
            }

            $correct = $question->correctOption();
            $selected = $question->selected_option_id;
            $weightCents = $this->toCents($itemSnapshot['weight'] ?? 0);

            if ($selected !== null && $correct !== null && (int) $correct['bank_option_id'] === $selected) {
                $itemCents = $weightCents;
            } elseif ($selected !== null) {
                $itemCents = $incorrectCents;
            } else {
                $itemCents = $unansweredCents;
            }

            $categoryTotals[$categoryId]['score_cents'] += $itemCents;
            $totalCents += $itemCents;
        }

        usort($categoryTotals, fn (array $a, array $b): int => [$a['category_name'], $a['category_id']] <=> [$b['category_name'], $b['category_id']]);

        $categoryScores = array_map(fn (array $category): array => [
            'category_id' => $category['category_id'],
            'category_name' => $category['category_name'],
            'score' => $this->fromCents($category['score_cents']),
        ], $categoryTotals);

        return [
            'score' => $this->fromCents($totalCents),
            'score_cents' => $totalCents,
            'category_scores' => $categoryScores,
            'passed' => $totalCents >= $passingGradeCents,
        ];
    }

    public function toCents(mixed $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    public function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }
}
