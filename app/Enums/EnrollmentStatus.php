<?php

namespace App\Enums;

enum EnrollmentStatus: string
{
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Submitted = 'submitted';

    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Belum mulai',
            self::InProgress => 'Sedang mengerjakan',
            self::Submitted => 'Selesai',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
