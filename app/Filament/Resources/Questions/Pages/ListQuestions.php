<?php

namespace App\Filament\Resources\Questions\Pages;

use App\Filament\Resources\Questions\QuestionResource;
use App\Services\Import\QuestionImportService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Livewire\WithFileUploads;
use Throwable;

class ListQuestions extends ListRecords
{
    use WithFileUploads;

    protected static string $resource = QuestionResource::class;

    /** @var mixed */
    public $file = null;

    /** @var array{error: string|null, rows: array<int, array<string, mixed>>, summary: array<string, int>}|null */
    public ?array $preview = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label('Impor Excel')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->modalHeading('Impor Soal')
                ->modalWidth(Width::FiveExtraLarge)
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup')
                ->mountUsing(function (): void {
                    $this->reset(['file', 'preview']);
                    $this->resetValidation();
                })
                ->modalContent(fn (): View => view('filament.questions.import-question', [
                    'preview' => $this->preview,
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
            $this->preview = app(QuestionImportService::class)->preview($this->file->getRealPath());
        } catch (Throwable) {
            $this->preview = [
                'error' => 'File XLSX tidak dapat dibaca. Pastikan file tidak rusak dan gunakan template yang tersedia.',
                'rows' => [],
                'summary' => ['total' => 0, 'valid' => 0, 'duplicate' => 0, 'failed' => 0],
            ];
        }
    }

    public function confirmImport(): void
    {
        if ($this->preview === null || $this->preview['error'] !== null || $this->preview['rows'] === []) {
            return;
        }

        $result = app(QuestionImportService::class)->import($this->preview['rows']);

        Notification::make()
            ->success()
            ->title('Impor soal selesai')
            ->body("{$result['created']} soal baru dibuat.")
            ->send();

        $this->reset(['file', 'preview']);

        $this->redirect(QuestionResource::getUrl('index'));
    }
}
