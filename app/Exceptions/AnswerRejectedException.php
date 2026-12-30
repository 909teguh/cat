<?php

namespace App\Exceptions;

use RuntimeException;

class AnswerRejectedException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function deadlinePassed(): self
    {
        return new self('deadline_passed', 'Waktu ujian sudah berakhir.');
    }

    public static function alreadySubmitted(): self
    {
        return new self('submitted', 'Ujian sudah disubmit.');
    }

    public static function invalidQuestion(): self
    {
        return new self('invalid_question', 'Soal tidak ditemukan pada paket ujian Anda.');
    }

    public static function invalidOption(): self
    {
        return new self('invalid_option', 'Opsi jawaban tidak valid.');
    }
}
