<?php

namespace App\Services\Exam;

use App\Exceptions\InsufficientQuestionStockException;
use App\Models\ExamComposition;
use App\Models\Question;
use App\Support\Randomizer;
use Illuminate\Support\Collection;

class QuestionAllocator
{
    /**
     * Allocate distinct questions to every composition line.
     *
     * @param  Collection<int, ExamComposition>  $compositions
     * @param  Collection<int, Question>  $questions
     * @return array<int, array{composition: ExamComposition, question: Question}>
     */
    public function allocate(Collection $compositions, Collection $questions): array
    {
        $slots = [];

        foreach ($compositions as $composition) {
            for ($i = 0; $i < $composition->question_count; $i++) {
                $slots[] = $composition;
            }
        }

        if ($slots === []) {
            throw InsufficientQuestionStockException::forExam();
        }

        /** @var Collection<int, Question> $pool */
        $pool = Randomizer::shuffle($questions)->values();

        $candidates = [];

        foreach ($slots as $slotIndex => $composition) {
            $candidates[$slotIndex] = $pool
                ->keys()
                ->filter(fn (int $questionIndex): bool => $composition->matches($pool[$questionIndex]))
                ->values()
                ->all();
        }

        $matchedQuestion = array_fill(0, $pool->count(), -1);
        $matchedSlot = array_fill(0, count($slots), -1);

        $assign = function (int $slotIndex, array &$seen) use (&$assign, $candidates, &$matchedQuestion, &$matchedSlot): bool {
            foreach ($candidates[$slotIndex] as $questionIndex) {
                if (isset($seen[$questionIndex])) {
                    continue;
                }

                $seen[$questionIndex] = true;

                if ($matchedQuestion[$questionIndex] === -1
                    || $assign($matchedQuestion[$questionIndex], $seen)) {
                    $matchedQuestion[$questionIndex] = $slotIndex;
                    $matchedSlot[$slotIndex] = $questionIndex;

                    return true;
                }
            }

            return false;
        };

        foreach (array_keys($slots) as $slotIndex) {
            $seen = [];

            if (! $assign($slotIndex, $seen)) {
                throw InsufficientQuestionStockException::forExam();
            }
        }

        $allocated = [];

        foreach ($matchedSlot as $slotIndex => $questionIndex) {
            if ($questionIndex < 0) {
                continue;
            }

            $allocated[] = [
                'composition' => $slots[$slotIndex],
                'question' => $pool[$questionIndex],
            ];
        }

        return $allocated;
    }
}
