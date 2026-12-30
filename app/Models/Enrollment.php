<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use App\Support\TokenGenerator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $exam_session_id
 * @property int $participant_id
 * @property string $token
 * @property string $token_hash
 * @property string|null $device_id
 * @property CarbonImmutable|null $started_at
 * @property int $extra_minutes
 * @property CarbonImmutable|null $deadline_at
 * @property array<string, mixed>|null $exam_snapshot
 * @property CarbonImmutable|null $submitted_at
 * @property string|null $score
 * @property array<int, array<string, mixed>>|null $category_scores
 * @property bool|null $passed
 * @property EnrollmentStatus $status
 */
#[Fillable([
    'exam_session_id',
    'participant_id',
    'token',
    'token_hash',
    'device_id',
    'started_at',
    'extra_minutes',
    'deadline_at',
    'exam_snapshot',
    'submitted_at',
    'score',
    'category_scores',
    'passed',
    'status',
])]
#[Hidden(['token', 'token_hash'])]
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Enrollment $enrollment): void {
            $generator = app(TokenGenerator::class);

            if (blank($enrollment->token)) {
                do {
                    $token = $generator->token();
                    $hash = $generator->hashToken($token);
                } while (static::query()->where('token_hash', $hash)->exists());

                $enrollment->token = $token;
                $enrollment->token_hash = $hash;
            } elseif (blank($enrollment->token_hash)) {
                $enrollment->token_hash = $generator->hashToken((string) $enrollment->token);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'started_at' => 'datetime',
            'extra_minutes' => 'integer',
            'deadline_at' => 'datetime',
            'exam_snapshot' => 'array',
            'submitted_at' => 'datetime',
            'score' => 'decimal:2',
            'category_scores' => 'array',
            'passed' => 'boolean',
            'status' => EnrollmentStatus::class,
        ];
    }

    /**
     * @return BelongsTo<ExamSession, $this>
     */
    public function examSession(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class);
    }

    /**
     * @return BelongsTo<Participant, $this>
     */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /**
     * @return HasMany<EnrollmentQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(EnrollmentQuestion::class)->orderBy('position');
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function hasStarted(): bool
    {
        return $this->started_at !== null;
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null || $this->status === EnrollmentStatus::Submitted;
    }

    public function isExpired(?CarbonInterface $moment = null): bool
    {
        $moment ??= now();

        return $this->deadline_at !== null && $moment->greaterThanOrEqualTo($this->deadline_at);
    }

    public function isDeviceBoundTo(?string $deviceId): bool
    {
        return $this->device_id !== null && $deviceId !== null && hash_equals($this->device_id, $deviceId);
    }

    public function remainingSeconds(?CarbonInterface $moment = null): int
    {
        if ($this->deadline_at === null) {
            return 0;
        }

        $moment ??= now();

        return max(0, (int) floor($moment->diffInSeconds($this->deadline_at, false)));
    }
}
