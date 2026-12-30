<?php

namespace App\Filament\Resources\Questions\Schemas;

use App\Enums\QuestionDifficulty;
use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class QuestionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('category_id')
                    ->label('Kategori')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('difficulty')
                    ->label('Tingkat kesulitan')
                    ->options(QuestionDifficulty::options())
                    ->required(),
                RichEditor::make('body')
                    ->label('Pertanyaan')
                    ->required()
                    ->columnSpanFull(),
                FileUpload::make('image_path')
                    ->label('Gambar soal (opsional)')
                    ->image()
                    ->disk('public')
                    ->directory('question-images')
                    ->maxSize(2048)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->columnSpanFull(),
                Repeater::make('options')
                    ->label('Opsi jawaban A–E')
                    ->relationship('options')
                    ->schema([
                        Textarea::make('body')
                            ->label('Teks opsi')
                            ->required()
                            ->rows(2),
                        Toggle::make('is_correct')
                            ->label('Jawaban benar')
                            ->live()
                            ->afterStateUpdated(function (Toggle $component, mixed $state, Get $get, Set $set): void {
                                if (! $state) {
                                    return;
                                }

                                $currentPath = $component->getStatePath();
                                $repeaterPath = (string) str($currentPath)->beforeLast('.')->beforeLast('.');
                                $options = $get($repeaterPath, isAbsolute: true);

                                if (! is_array($options)) {
                                    return;
                                }

                                foreach (array_keys($options) as $itemKey) {
                                    $path = "{$repeaterPath}.{$itemKey}.is_correct";

                                    if ($path !== $currentPath) {
                                        $set($path, false, isAbsolute: true);
                                    }
                                }
                            }),
                    ])
                    ->defaultItems(5)
                    ->minItems(5)
                    ->maxItems(5)
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->rule(static function (): Closure {
                        return static function (string $attribute, mixed $value, Closure $fail): void {
                            $correctCount = is_array($value)
                                ? collect($value)->filter(fn (mixed $option): bool => is_array($option) && (bool) ($option['is_correct'] ?? false))->count()
                                : 0;

                            if ($correctCount !== 1) {
                                $fail('Pilih tepat satu jawaban benar.');
                            }
                        };
                    })
                    ->columns(2)
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('Soal aktif')
                    ->default(true),
            ]);
    }
}
