<?php

namespace App\Filament\Resources\ExamSessions\Tables;

use App\Enums\SessionStatus;
use App\Filament\Pages\SessionMonitor;
use App\Filament\Pages\SessionParticipants;
use App\Models\ExamSession;
use App\Models\User;
use App\Services\Exam\SessionActivator;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class ExamSessionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('exam.name')->label('Ujian')->searchable()->sortable(),
                TextColumn::make('name')->label('Sesi')->searchable()->sortable(),
                TextColumn::make('opens_at')->label('Buka')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('closes_at')->label('Tutup')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('pin')->label('PIN')->copyable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (SessionStatus|string $state): string => $state instanceof SessionStatus ? $state->label() : SessionStatus::from($state)->label()),
                TextColumn::make('enrollments_count')->counts('enrollments')->label('Peserta'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(SessionStatus::options()),
                SelectFilter::make('exam_id')
                    ->label('Ujian')
                    ->relationship('exam', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                Action::make('monitor')
                    ->label('Pantau')
                    ->url(fn (ExamSession $record): string => SessionMonitor::getUrl(['session' => $record->getKey()])),
                Action::make('participants')
                    ->label('Peserta & Kartu')
                    ->url(fn (ExamSession $record): string => SessionParticipants::getUrl(['session' => $record->getKey()]))
                    ->visible(function (): bool {
                        $user = auth()->user();

                        return $user instanceof User && $user->isAdmin();
                    }),
                Action::make('activate')
                    ->label('Aktifkan')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (ExamSession $record): bool => $record->status === SessionStatus::Draft)
                    ->action(function (ExamSession $record): void {
                        try {
                            app(SessionActivator::class)->activate($record);

                            Notification::make()->success()->title('Sesi berhasil diaktifkan.')->send();
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Sesi gagal diaktifkan')
                                ->body(collect($exception->errors())->flatten()->first())
                                ->send();
                        }
                    }),
                Action::make('close')
                    ->label('Tutup')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (ExamSession $record): bool => $record->status === SessionStatus::Active)
                    ->action(function (ExamSession $record): void {
                        try {
                            app(SessionActivator::class)->close($record);

                            Notification::make()->success()->title('Sesi ditutup.')->send();
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Sesi gagal ditutup')
                                ->body(collect($exception->errors())->flatten()->first())
                                ->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('opens_at', 'desc');
    }
}
