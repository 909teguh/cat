<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Participant Token & Session PIN
    |--------------------------------------------------------------------------
    */

    'token_length' => 8,
    'token_alphabet' => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789',
    'pin_length' => 6,

    /*
    |--------------------------------------------------------------------------
    | Participant Login Throttling
    |--------------------------------------------------------------------------
    */

    'login_max_attempts' => 5,
    'login_decay_seconds' => 60,

    /*
    |--------------------------------------------------------------------------
    | Device Binding
    |--------------------------------------------------------------------------
    */

    'device_cookie' => 'exam_device',
    'device_cookie_minutes' => 60 * 24 * 365,

    /*
    |--------------------------------------------------------------------------
    | Exam Defaults & Limits
    |--------------------------------------------------------------------------
    */

    'question_images_enabled' => true,
    'simulation_enabled' => true,
    'max_extra_minutes' => 240,

    'exam_type_defaults' => [
        'default_duration_minutes' => 60,
        'default_passing_grade' => 60,
        'late_full_duration' => true,
        'incorrect_score' => 0,
        'unanswered_score' => 0,
        'show_pass_status_to_participant' => false,
    ],

    'supported_difficulties' => ['easy', 'medium', 'hard'],

    /*
    |--------------------------------------------------------------------------
    | Berita Acara
    |--------------------------------------------------------------------------
    */

    'berita_acara' => [
        'header' => 'PEMERINTAH KOTA PADANG',
        'subheader' => 'BADAN KEPEGAWAIAN DAN PENGEMBANGAN SUMBER DAYA MANUSIA',
        'address' => 'Jl. Bagindo Aziz Chan No. I Aie Pacah Padang.',
        'title' => 'BERITA ACARA PELAKSANAAN UJIAN',
        'signatures' => [
            ['label' => 'Pengawas', 'name' => '', 'nip' => ''],
            ['label' => 'Kepala BKPSDM Kota Padang', 'name' => '', 'nip' => ''],
        ],
    ],

];
