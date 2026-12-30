<?php

use App\Filament\Resources\Participants\Pages\ListParticipants;
use App\Filament\Resources\Participants\ParticipantResource;
use App\Models\Participant;
use App\Models\User;
use App\Services\Import\ParticipantImportService;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    $this->service = app(ParticipantImportService::class);
});

function participantImportPreview(ParticipantImportService $service, array $rows): array
{
    $path = makeXlsx($rows);

    try {
        return $service->preview($path);
    } finally {
        @unlink($path);
    }
}

test('imports 50 participants with exact 18 digit NIP including leading zeros', function () {
    $rows = [['NIP', 'Nama']];

    for ($i = 1; $i <= 50; $i++) {
        $rows[] = [sprintf('00%016d', $i), 'Peserta '.$i];
    }

    $preview = participantImportPreview($this->service, $rows);

    expect($preview['error'])->toBeNull()
        ->and($preview['summary']['valid'])->toBe(50)
        ->and($preview['summary']['failed'])->toBe(0);

    $result = $this->service->import($preview['rows'], true);

    expect($result['created'])->toBe(50)
        ->and(Participant::query()->count())->toBe(50)
        ->and(Participant::query()->where('nip', '000000000000000001')->first()?->name)->toBe('Peserta 1')
        ->and(Participant::query()->where('nip', '000000000000000050')->exists())->toBeTrue();
});

test('rejects numeric NIP cells because precision may already be lost', function () {
    $rows = [
        ['NIP', 'Nama'],
        [123456789012345678, 'Peserta Angka'],
        ['000000000000000002', 'Peserta Teks'],
    ];

    $preview = participantImportPreview($this->service, $rows);

    expect($preview['rows'][0]['status'])->toBe('failed')
        ->and($preview['rows'][0]['reason'])->toContain('sel teks')
        ->and($preview['rows'][1]['status'])->toBe('valid');

    $this->service->import($preview['rows'], true);

    expect(Participant::query()->count())->toBe(1)
        ->and(Participant::query()->where('nip', '000000000000000002')->exists())->toBeTrue();
});

test('rejects invalid NIP length and empty names', function () {
    $rows = [
        ['NIP', 'Nama'],
        ['12345', 'NIP Pendek'],
        ['000000000000000003', ''],
        ['000000000000000004', 'Nama Valid'],
    ];

    $preview = participantImportPreview($this->service, $rows);

    expect($preview['rows'][0]['status'])->toBe('failed')
        ->and($preview['rows'][0]['reason'])->toContain('18 digit')
        ->and($preview['rows'][1]['status'])->toBe('failed')
        ->and($preview['rows'][2]['status'])->toBe('valid');
});

test('marks duplicate NIP within the file and imports only the first row', function () {
    $rows = [
        ['NIP', 'Nama'],
        ['000000000000000005', 'Pertama'],
        ['000000000000000005', 'Kedua'],
    ];

    $preview = participantImportPreview($this->service, $rows);

    expect($preview['rows'][0]['status'])->toBe('valid')
        ->and($preview['rows'][1]['status'])->toBe('duplicate')
        ->and($preview['rows'][1]['reason'])->toContain('baris 2');

    $this->service->import($preview['rows'], true);

    expect(Participant::query()->count())->toBe(1)
        ->and(Participant::query()->first()->name)->toBe('Pertama');
});

test('existing NIP is not recreated and name change requires confirmation', function () {
    Participant::factory()->create(['nip' => '000000000000000006', 'name' => 'Nama Lama']);
    Participant::factory()->create(['nip' => '000000000000000007', 'name' => 'Tetap']);

    $rows = [
        ['NIP', 'Nama'],
        ['000000000000000006', 'Nama Baru'],
        ['000000000000000007', 'Tetap'],
    ];

    $preview = participantImportPreview($this->service, $rows);

    expect($preview['rows'][0]['status'])->toBe('name_change')
        ->and($preview['rows'][0]['existing_name'])->toBe('Nama Lama')
        ->and($preview['rows'][1]['status'])->toBe('unchanged');

    $this->service->import($preview['rows'], false);

    expect(Participant::query()->count())->toBe(2)
        ->and(Participant::query()->where('nip', '000000000000000006')->first()->name)->toBe('Nama Lama');

    $result = $this->service->import($preview['rows'], true);

    expect($result['created'])->toBe(0)
        ->and($result['updated'])->toBe(1)
        ->and(Participant::query()->where('nip', '000000000000000006')->first()->name)->toBe('Nama Baru')
        ->and(Participant::query()->where('nip', '000000000000000007')->first()->name)->toBe('Tetap');
});

test('admin imports participants from the participants page modal and returns to the list', function () {
    $admin = User::factory()->admin()->create();
    $path = makeXlsx([
        ['NIP', 'Nama'],
        ['000000000000000011', 'Peserta Modal'],
    ]);

    try {
        $file = UploadedFile::fake()->createWithContent('peserta.xlsx', (string) file_get_contents($path));

        $this->actingAs($admin);

        Livewire::test(ListParticipants::class)
            ->mountAction('import')
            ->assertActionMounted('import')
            ->set('file', $file)
            ->assertSet('preview.summary.valid', 1)
            ->call('confirmImport')
            ->assertRedirect(ParticipantResource::getUrl('index'));
    } finally {
        @unlink($path);
    }

    expect(Participant::query()->where('nip', '000000000000000011')->value('name'))->toBe('Peserta Modal');
});

test('participant template can be read by the importer', function () {
    $path = storage_path('framework/testing/participant-template-'.uniqid().'.xlsx');

    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }

    $this->service->writeTemplate($path);
    $preview = $this->service->preview($path);
    @unlink($path);

    expect($preview['error'])->toBeNull()
        ->and($preview['summary']['total'])->toBe(0);
});
