<?php

namespace App\Models;

use App\Enums\QuestionDifficulty;
use App\Support\QuestionHtmlSanitizer;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $category_id
 * @property QuestionDifficulty $difficulty
 * @property string $body
 * @property string|null $image_path
 * @property bool $is_active
 */
#[Fillable(['category_id', 'difficulty', 'body', 'image_path', 'is_active'])]
class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'difficulty' => QuestionDifficulty::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function body(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => QuestionHtmlSanitizer::clean($value),
        );
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<QuestionOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('id');
    }

    /**
     * @return HasMany<EnrollmentQuestion, $this>
     */
    public function enrollmentQuestions(): HasMany
    {
        return $this->hasMany(EnrollmentQuestion::class);
    }

    public function isUsedInAnyPackage(): bool
    {
        return $this->enrollmentQuestions()->exists();
    }
}
