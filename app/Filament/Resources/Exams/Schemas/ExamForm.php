<?php

namespace App\Filament\Resources\Exams\Schemas;

use App\Enums\QuestionDifficulty;
use App\Models\Category;
use App\Models\ExamType;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class ExamForm
{
    public static function configure(Schema $schema): Schema
    {
        $defaults = config('exam.exam_type_defaults');

        return $schema
            ->components([
                Select::make('exam_type_id')
                    ->label('Jenis ujian')
                    ->relationship('examType', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, ?string $state): void {
                        if (blank($state)) {
                            return;
                        }

                        $examType = ExamType::query()->find($state);

                        if (! $examType instanceof ExamType) {
                            return;
                        }

                        $settings = $examType->typedSettings();
                        $set('duration_minutes', $settings->defaultDurationMinutes);
                        $set('passing_grade', (float) $settings->defaultPassingGrade);
                    }),
                TextInput::make('name')
                    ->label('Nama ujian')
                    ->required()
                    ->maxLength(255),
                TextInput::make('duration_minutes')
                    ->label('Durasi (menit)')
                    ->numeric()
                    ->integer()
                    ->required()
                    ->minValue(1)
                    ->maxValue(600)
                    ->default($defaults['default_duration_minutes']),
                TextInput::make('passing_grade')
                    ->label('Passing grade')
                    ->helperText('Skor total dihitung dari jumlah bobot jawaban benar.')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->default($defaults['default_passing_grade']),
                Repeater::make('compositions')
                    ->label('Komposisi soal')
                    ->relationship('compositions')
                    ->schema([
                        Select::make('category_id')
                            ->label('Kategori')
                            ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required(),
                        Select::make('difficulty')
                            ->label('Tingkat')
                            ->options(QuestionDifficulty::options())
                            ->placeholder('Semua tingkat'),
                        TextInput::make('question_count')
                            ->label('Jumlah soal')
                            ->numeric()
                            ->integer()
                            ->required()
                            ->minValue(1),
                        TextInput::make('weight')
                            ->label('Bobot per soal')
                            ->numeric()
                            ->required()
                            ->minValue(0.01)
                            ->default(1),
                    ])
                    ->minItems(1)
                    ->defaultItems(1)
                    ->columns(4)
                    ->columnSpanFull(),
            ]);
    }
}
