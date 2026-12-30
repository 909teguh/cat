<?php

namespace App\Filament\Resources\ExamTypes\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ExamTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        $defaults = config('exam.exam_type_defaults');

        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama jenis ujian')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('settings.default_duration_minutes')
                    ->label('Durasi bawaan (menit)')
                    ->numeric()
                    ->integer()
                    ->required()
                    ->minValue(1)
                    ->maxValue(600)
                    ->default($defaults['default_duration_minutes']),
                TextInput::make('settings.default_passing_grade')
                    ->label('Passing grade bawaan')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->default($defaults['default_passing_grade']),
                Toggle::make('settings.late_full_duration')
                    ->label('Peserta terlambat tetap mendapat durasi penuh')
                    ->default($defaults['late_full_duration']),
                TextInput::make('settings.incorrect_score')
                    ->label('Nilai untuk jawaban salah')
                    ->numeric()
                    ->required()
                    ->default($defaults['incorrect_score']),
                TextInput::make('settings.unanswered_score')
                    ->label('Nilai untuk soal kosong')
                    ->numeric()
                    ->required()
                    ->default($defaults['unanswered_score']),
                Toggle::make('settings.show_pass_status_to_participant')
                    ->label('Tampilkan status lulus kepada peserta')
                    ->default($defaults['show_pass_status_to_participant']),
            ]);
    }
}
