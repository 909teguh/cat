<?php

namespace App\Filament\Resources\Participants\Pages;

use App\Filament\Resources\Participants\ParticipantResource;
use App\Services\Import\ParticipantImportService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Livewire\WithFileUploads;
use Throwable;

class ListParticipants extends ListRecords
{
    use WithFileUploads;

    protected static string $resource = ParticipantResource::class;

    /** @var mixed */
    public $file = null;

    /** @var array{error: string|null, rows: array<int, array<string, mixed>>, summary: array<string, int>}|null */
    public ?array $preview = null;

    public bool $applyNameChanges = true;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label('Impor Excel')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->modalHeading('Impor Peserta')
                ->modalWidth(Width::FiveExtraLarge)
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup')
                ->mountUsing(function (): void {
                    $this->reset(['file', 'preview']);
                    $this->applyNameChanges = true;
                    $this->resetValidation();
                })
                ->modalContent(fn (): View => view('filament.participants.import-participant', [
                    'preview' => $this->preview,
                    'applyNameChanges' => $this->applyNameChanges,
                ])),
            CreateAction::make(),
        ];
    }

    public function updatedFile(): void
    {
        $this->resetValidation();
        $this->preview = null;

        $this->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:5120'],
        ], [
            'file.mimes' => 'File harus berformat XLSX.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        try {
            $this->preview = app(ParticipantImportService::class)->preview($this->file->getRealPath());
        } catch (Throwable) {
            $this->preview = [
                'error' => 'File XLSX tidak dapat dibaca. Pastikan file tidak rusak dan gunakan template yang tersedia.',
                'rows' => [],
                'summary' => ['total' => 0, 'valid' => 0, 'name_change' => 0, 'unchanged' => 0, 'duplicate' => 0, 'failed' => 0],
            ];
        }
    }

    public function confirmImport(): void
    {
        if ($this->preview === null || $this->preview['error'] !== null || $this->preview['rows'] === []) {
            return;
        }

        $result = app(ParticipantImportService::class)->import($this->preview['rows'], $this->applyNameChanges);

        Notification::make()
            ->success()
            ->title('Impor peserta selesai')
            ->body("{$result['created']} peserta baru dibuat, {$result['updated']} nama diperbarui.")
            ->send();

        $this->reset(['file', 'preview', 'applyNameChanges']);

        $this->redirect(ParticipantResource::getUrl('index'));
    }
}
