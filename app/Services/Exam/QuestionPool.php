<?php

namespace App\Services\Exam;

use App\Models\Exam;
use App\Models\Question;
use Illuminate\Support\Collection;

class QuestionPool
{
    /**
     * @return Collection<int, Question>
     */
    public function forExam(Exam $exam): Collection
    {
        $categoryIds = $exam->compositions->pluck('category_id')->unique()->values();

        if ($categoryIds->isEmpty()) {
            return collect();
        }

        return Question::query()
            ->where('is_active', true)
            ->whereIn('category_id', $categoryIds)
            ->with('options')
            ->get()
            ->filter(function (Question $question): bool {
                $options = $question->options;

                return $options->count() >= 2
                    && $options->where('is_correct', true)->count() === 1;
            })
            ->values();
    }
}
