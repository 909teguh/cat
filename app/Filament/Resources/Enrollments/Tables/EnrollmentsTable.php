<?php

namespace App\Filament\Resources\Enrollments\Tables;

use App\Enums\EnrollmentStatus;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class EnrollmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('examSession.name')->label('Sesi')->searchable()->sortable(),
                TextColumn::make('participant.nip')->label('NIP')->searchable()->copyable(),
                TextColumn::make('participant.name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('token')->label('Token')->copyable(),
                TextColumn::make('device_id')
                    ->label('Perangkat')
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? Str::limit($state, 8, '…') : '-')
                    ->placeholder('-'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (EnrollmentStatus|string $state): string => $state instanceof EnrollmentStatus ? $state->label() : EnrollmentStatus::from($state)->label()),
                TextColumn::make('started_at')->label('Mulai')->dateTime('d M Y H:i')->placeholder('-')->sortable(),
                TextColumn::make('deadline_at')->label('Batas waktu')->dateTime('d M Y H:i')->placeholder('-')->sortable(),
                TextColumn::make('score')->label('Skor')->placeholder('-')->sortable(),
                IconColumn::make('passed')->label('Lulus')->boolean()->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('exam_session_id')
                    ->label('Sesi')
                    ->relationship('examSession', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(EnrollmentStatus::options()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
