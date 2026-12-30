<?php

namespace App\Filament\Resources\Exams\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ExamsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama ujian')->searchable()->sortable(),
                TextColumn::make('examType.name')->label('Jenis')->sortable(),
                TextColumn::make('duration_minutes')->label('Durasi (menit)')->sortable(),
                TextColumn::make('passing_grade')->label('Passing grade')->sortable(),
                TextColumn::make('sessions_count')->counts('sessions')->label('Sesi'),
                TextColumn::make('updated_at')->label('Diperbarui')->dateTime('d M Y H:i')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('name');
    }
}
