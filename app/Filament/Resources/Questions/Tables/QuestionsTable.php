<?php

namespace App\Filament\Resources\Questions\Tables;

use App\Enums\QuestionDifficulty;
use App\Models\Question;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class QuestionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('body')
                    ->label('Pertanyaan')
                    ->formatStateUsing(fn (string $state): string => Str::limit(strip_tags($state), 80))
                    ->searchable(),
                TextColumn::make('category.name')->label('Kategori')->sortable(),
                TextColumn::make('difficulty')
                    ->label('Tingkat')
                    ->badge()
                    ->formatStateUsing(fn (QuestionDifficulty|string $state): string => $state instanceof QuestionDifficulty ? $state->label() : QuestionDifficulty::from($state)->label()),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                IconColumn::make('image_path')->label('Gambar')->boolean()->state(fn (Question $record): bool => filled($record->image_path)),
                TextColumn::make('updated_at')->label('Diperbarui')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('category_id')
                    ->label('Kategori')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('difficulty')
                    ->label('Tingkat')
                    ->options(QuestionDifficulty::options()),
                TernaryFilter::make('is_active')->label('Status aktif'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (Question $record): bool => ! $record->isUsedInAnyPackage()),
            ])
            ->defaultSort('id', 'desc');
    }
}
