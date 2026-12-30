<?php

namespace App\Filament\Resources\Enrollments\Schemas;

use App\Models\Enrollment;
use App\Models\Participant;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class EnrollmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('exam_session_id')
                    ->label('Sesi ujian')
                    ->relationship('examSession', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->disabled(fn (?Enrollment $record): bool => $record?->started_at !== null),
                Select::make('participant_id')
                    ->label('Peserta')
                    ->relationship('participant', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Participant $record): string => $record->nip.' — '.$record->name)
                    ->searchable()
                    ->preload()
                    ->required()
                    ->disabled(fn (?Enrollment $record): bool => $record?->started_at !== null),
            ]);
    }
}
