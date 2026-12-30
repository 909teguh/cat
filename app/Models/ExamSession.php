<?php

namespace App\Models;

use App\Enums\SessionStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ExamSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $exam_id
 * @property string $name
 * @property CarbonImmutable $opens_at
 * @property CarbonImmutable $closes_at
 * @property string $pin
 * @property SessionStatus $status
 */
#[Fillable(['exam_id', 'name', 'opens_at', 'closes_at', 'pin', 'status'])]
#[Hidden(['pin'])]
class ExamSession extends Model
{
    /** @use HasFactory<ExamSessionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'pin' => 'encrypted',
            'status' => SessionStatus::class,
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
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function isActive(): bool
    {
        return $this->status === SessionStatus::Active;
    }

    public function isWithinSchedule(?CarbonInterface $moment = null): bool
    {
        $moment ??= now();

        return $moment->greaterThanOrEqualTo($this->opens_at)
            && $moment->lessThan($this->closes_at);
    }

    public function acceptsLogin(?CarbonInterface $moment = null): bool
    {
        return $this->isActive() && $this->isWithinSchedule($moment);
    }

    public function canBeDeleted(): bool
    {
        return ! $this->enrollments()->whereNotNull('started_at')->exists();
    }
}
