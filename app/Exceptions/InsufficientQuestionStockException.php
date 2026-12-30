<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientQuestionStockException extends RuntimeException
{
    public static function forExam(): self
    {
        return new self('Stok soal aktif tidak memenuhi komposisi ujian.');
    }
}
