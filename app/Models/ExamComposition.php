<?php

namespace App\Models;

use App\Enums\QuestionDifficulty;
use Database\Factories\ExamCompositionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $exam_id
 * @property int $category_id
 * @property QuestionDifficulty|null $difficulty
 * @property int $question_count
 * @property string $weight
 */
#[Fillable(['exam_id', 'category_id', 'difficulty', 'question_count', 'weight'])]
class ExamComposition extends Model
{
    /** @use HasFactory<ExamCompositionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'difficulty' => QuestionDifficulty::class,
            'question_count' => 'integer',
            'weight' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Exam, $this>
     */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function matches(Question $question): bool
    {
        return $question->category_id === $this->category_id
            && ($this->difficulty === null || $question->difficulty === $this->difficulty);
    }
}
