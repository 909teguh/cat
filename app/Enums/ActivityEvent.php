<?php

namespace App\Enums;

enum ActivityEvent: string
{
    case Login = 'login';
    case Start = 'start';
    case AnswerChanged = 'answer_changed';
    case TabSwitch = 'tab_switch';
    case DeviceReset = 'device_reset';
    case TimeAdded = 'time_added';
    case Submitted = 'submitted';
    case AutoSubmitted = 'auto_submitted';
    case StartFailed = 'start_failed';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Login',
            self::Start => 'Mulai ujian',
            self::AnswerChanged => 'Ubah jawaban',
            self::TabSwitch => 'Pindah tab',
            self::DeviceReset => 'Reset perangkat',
            self::TimeAdded => 'Tambah waktu',
            self::Submitted => 'Submit',
            self::AutoSubmitted => 'Auto-submit',
            self::StartFailed => 'Gagal mulai',
        };
    }
}
