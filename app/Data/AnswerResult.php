<?php

namespace App\Data;

final readonly class AnswerResult
{
    public function __construct(
        public bool $accepted,
        public bool $stale,
        public ?string $selectedOptionKey,
        public int $revision,
        public int $remainingSeconds,
        public string $serverNow,
        public bool $submitted = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'accepted' => $this->accepted,
            'stale' => $this->stale,
            'selected_option_key' => $this->selectedOptionKey,
            'revision' => $this->revision,
            'remaining_seconds' => $this->remainingSeconds,
            'server_now' => $this->serverNow,
            'submitted' => $this->submitted,
        ];
    }
}
