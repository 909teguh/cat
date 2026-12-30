<?php

namespace App\Filament\Resources\ActivityLogs\Tables;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\ExamSession;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ActivityLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i:s')->sortable(),
                TextColumn::make('enrollment.examSession.name')->label('Sesi')->searchable()->sortable(),
                TextColumn::make('enrollment.participant.nip')->label('NIP')->searchable(),
                TextColumn::make('enrollment.participant.name')->label('Peserta')->searchable(),
                TextColumn::make('event')
                    ->label('Peristiwa')
                    ->badge()
                    ->formatStateUsing(fn (ActivityEvent|string $state): string => $state instanceof ActivityEvent ? $state->label() : ActivityEvent::from($state)->label()),
                TextColumn::make('user.name')->label('Petugas')->placeholder('Peserta/Sistem'),
                TextColumn::make('meta')
                    ->label('Detail')
                    ->state(function (ActivityLog $record): string {
                        $meta = $record->meta;

                        if (blank($meta)) {
                            return '-';
                        }

                        $encoded = json_encode($meta, JSON_UNESCAPED_UNICODE);

                        return $encoded === false ? '-' : Str::limit($encoded, 80);
                    })
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label('Peristiwa')
                    ->options(collect(ActivityEvent::cases())->mapWithKeys(fn (ActivityEvent $event): array => [$event->value => $event->label()])->all()),
                SelectFilter::make('exam_session_id')
                    ->label('Sesi')
                    ->options(fn (): array => ExamSession::query()->orderByDesc('opens_at')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->whereHas(
                            'enrollment',
                            fn (Builder $query): Builder => $query->where('exam_session_id', $data['value']),
                        ),
                    )),
            ])
            ->defaultSort('id', 'desc');
    }
}
