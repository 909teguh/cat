<?php

namespace App\Filament\Resources\ExamSessions\Schemas;

use App\Support\TokenGenerator;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ExamSessionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('exam_id')
                    ->label('Ujian')
                    ->relationship('exam', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('name')
                    ->label('Nama sesi')
                    ->required()
                    ->maxLength(255),
                DateTimePicker::make('opens_at')
                    ->label('Jadwal buka')
                    ->timezone('Asia/Jakarta')
                    ->seconds(false)
                    ->required(),
                DateTimePicker::make('closes_at')
                    ->label('Jadwal tutup')
                    ->timezone('Asia/Jakarta')
                    ->seconds(false)
                    ->after('opens_at')
                    ->required(),
                TextInput::make('pin')
                    ->label('PIN sesi')
                    ->length((int) config('exam.pin_length'))
                    ->rule('digits:'.config('exam.pin_length'))
                    ->required()
                    ->default(fn (): string => app(TokenGenerator::class)->pin())
                    ->helperText('6 digit angka. Tampilkan kepada peserta saat login.'),
            ]);
    }
}
