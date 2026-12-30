<?php

namespace App\Data;

final readonly class ExamTypeSettings
{
    public function __construct(
        public int $defaultDurationMinutes,
        public string $defaultPassingGrade,
        public bool $lateFullDuration,
        public string $incorrectScore,
        public string $unansweredScore,
        public bool $showPassStatusToParticipant,
    ) {}

    /**
     * @param  array<string, mixed>|null  $settings
     */
    public static function fromArray(?array $settings): self
    {
        $merged = array_merge(config('exam.exam_type_defaults'), $settings ?? []);

        return new self(
            defaultDurationMinutes: (int) $merged['default_duration_minutes'],
            defaultPassingGrade: number_format((float) $merged['default_passing_grade'], 2, '.', ''),
            lateFullDuration: (bool) $merged['late_full_duration'],
            incorrectScore: number_format((float) $merged['incorrect_score'], 2, '.', ''),
            unansweredScore: number_format((float) $merged['unanswered_score'], 2, '.', ''),
            showPassStatusToParticipant: (bool) $merged['show_pass_status_to_participant'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'default_duration_minutes' => $this->defaultDurationMinutes,
            'default_passing_grade' => (float) $this->defaultPassingGrade,
            'late_full_duration' => $this->lateFullDuration,
            'incorrect_score' => (float) $this->incorrectScore,
            'unanswered_score' => (float) $this->unansweredScore,
            'show_pass_status_to_participant' => $this->showPassStatusToParticipant,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function rules(): array
    {
        return [
            'default_duration_minutes' => 'required|integer|min:1|max:600',
            'default_passing_grade' => 'required|numeric|min:0|max:9999',
            'late_full_duration' => 'boolean',
            'incorrect_score' => 'required|numeric|min:-100|max:1000',
            'unanswered_score' => 'required|numeric|min:-100|max:1000',
            'show_pass_status_to_participant' => 'boolean',
        ];
    }
}
