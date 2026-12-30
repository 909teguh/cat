<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\EnrollmentQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $enrollment_id
 * @property int $question_id
 * @property int $position
 * @property array<string, mixed>|null $snapshot
 * @property int|null $selected_option_id
 * @property bool $is_flagged
 * @property int $revision
 * @property CarbonImmutable|null $answered_at
 */
#[Fillable([
    'enrollment_id',
    'question_id',
    'position',
    'snapshot',
    'selected_option_id',
    'is_flagged',
    'revision',
    'answered_at',
])]
#[Hidden(['snapshot'])]
class EnrollmentQuestion extends Model
{
    /** @use HasFactory<EnrollmentQuestionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'snapshot' => 'array',
            'is_flagged' => 'boolean',
            'revision' => 'integer',
            'answered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * @return BelongsTo<Question, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /**
     * @return BelongsTo<QuestionOption, $this>
     */
    public function selectedOption(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'selected_option_id');
    }

    /**
     * @return array{key: string, bank_option_id: int, body: string, is_correct: bool}|null
     */
    public function optionByKey(?string $key): ?array
    {
        if ($key === null) {
            return null;
        }

        foreach ($this->normalizedOptions() as $option) {
            if ($option['key'] === $key) {
                return $option;
            }
        }

        return null;
    }

    /**
     * @return array{key: string, bank_option_id: int, body: string, is_correct: bool}|null
     */
    public function correctOption(): ?array
    {
        foreach ($this->normalizedOptions() as $option) {
            if ($option['is_correct']) {
                return $option;
            }
        }

        return null;
    }

    public function selectedKey(): ?string
    {
        if ($this->selected_option_id === null) {
            return null;
        }

        foreach ($this->normalizedOptions() as $option) {
            if ($option['bank_option_id'] === $this->selected_option_id) {
                return $option['key'];
            }
        }

        return null;
    }

    /**
     * @return array<int, array{key: string, bank_option_id: int, body: string, is_correct: bool}>
     */
    private function normalizedOptions(): array
    {
        $options = $this->snapshot['options'] ?? [];

        if (! is_array($options)) {
            return [];
        }

        $normalized = [];

        foreach ($options as $option) {
            if (! is_array($option)) {
                continue;
            }

            $normalized[] = [
                'key' => (string) ($option['key'] ?? ''),
                'bank_option_id' => (int) ($option['bank_option_id'] ?? 0),
                'body' => (string) ($option['body'] ?? ''),
                'is_correct' => (bool) ($option['is_correct'] ?? false),
            ];
        }

        return $normalized;
    }
}
