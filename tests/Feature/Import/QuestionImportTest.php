<?php

use App\Enums\QuestionDifficulty;
use App\Filament\Resources\Questions\Pages\ListQuestions;
use App\Filament\Resources\Questions\QuestionResource;
use App\Models\Category;
use App\Models\Question;
use App\Models\User;
use App\Services\Import\QuestionImportService;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    $this->service = app(QuestionImportService::class);
    $this->category = Category::factory()->create(['name' => 'Kebangsaan']);
    $this->header = ['kategori', 'tingkat', 'pertanyaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'opsi_e', 'kunci'];
});

function questionImportPreview(QuestionImportService $service, array $rows): array
{
    $path = makeXlsx($rows);

    try {
        return $service->preview($path);
    } finally {
        @unlink($path);
    }
}

test('previews and imports valid questions with five options and one key', function () {
    $rows = [
        $this->header,
        ['Kebangsaan', 'mudah', 'Apa dasar negara Indonesia?', 'Pancasila', 'UUD', 'Bhinneka', 'NKRI', 'Garuda', 'a'],
        ['Kebangsaan', 'sulit', 'Siapa proklamator?', 'Soekarno-Hatta', 'Hatta', 'Soekarno', 'Sjahrir', 'Tan Malaka', 'A'],
    ];

    $preview = questionImportPreview($this->service, $rows);

    expect($preview['error'])->toBeNull()
        ->and($preview['summary']['valid'])->toBe(2)
        ->and($preview['summary']['failed'])->toBe(0);

    $result = $this->service->import($preview['rows']);

    expect($result['created'])->toBe(2)
        ->and(Question::query()->count())->toBe(2);

    $question = Question::query()->where('difficulty', QuestionDifficulty::Easy)->firstOrFail();

    expect($question->options)->toHaveCount(5)
        ->and($question->options->where('is_correct', true))->toHaveCount(1)
        ->and($question->options->firstWhere('is_correct', true)->body)->toBe('Pancasila');
});

test('reports unknown categories, invalid difficulty, and invalid key as failed', function () {
    $rows = [
        $this->header,
        ['Kategori Baru', 'mudah', 'Soal 1', 'A', 'B', 'C', 'D', 'E', 'A'],
        ['Kebangsaan', 'ekstrem', 'Soal 2', 'A', 'B', 'C', 'D', 'E', 'A'],
        ['Kebangsaan', 'sedang', 'Soal 3', 'A', 'B', 'C', 'D', 'E', 'F'],
    ];

    $preview = questionImportPreview($this->service, $rows);

    expect($preview['rows'][0]['status'])->toBe('failed')
        ->and($preview['rows'][0]['reason'])->toContain('belum terdaftar')
        ->and($preview['rows'][1]['status'])->toBe('failed')
        ->and($preview['rows'][1]['reason'])->toContain('Tingkat')
        ->and($preview['rows'][2]['status'])->toBe('failed')
        ->and($preview['rows'][2]['reason'])->toContain('Kunci');
});

test('flags duplicates in database and within file', function () {
    makeQuestion($this->category, QuestionDifficulty::Medium, null, 'A');
    $existingBody = Question::query()->firstOrFail()->body;

    $rows = [
        $this->header,
        ['Kebangsaan', 'sedang', strip_tags($existingBody), 'A', 'B', 'C', 'D', 'E', 'A'],
        ['Kebangsaan', 'sedang', 'Soal baru yang sama', 'A', 'B', 'C', 'D', 'E', 'B'],
        ['Kebangsaan', 'sedang', 'Soal baru yang sama', 'A', 'B', 'C', 'D', 'E', 'B'],
    ];

    $preview = questionImportPreview($this->service, $rows);

    expect($preview['rows'][0]['status'])->toBe('duplicate')
        ->and($preview['rows'][1]['status'])->toBe('valid')
        ->and($preview['rows'][2]['status'])->toBe('duplicate');

    $result = $this->service->import($preview['rows']);

    expect($result['created'])->toBe(1)
        ->and(Question::query()->count())->toBe(2);
});

test('imported question text is sanitized', function () {
    $rows = [
        $this->header,
        ['Kebangsaan', 'mudah', '<script>alert("x")</script>Soal aman', 'A', 'B', 'C', 'D', 'E', 'A'],
    ];

    $preview = questionImportPreview($this->service, $rows);
    $this->service->import($preview['rows']);

    $body = Question::query()->firstOrFail()->body;

    expect($body)->not->toContain('<script')
        ->and($body)->toContain('Soal aman');
});

test('admin imports questions from the questions page modal and returns to the list', function () {
    $admin = User::factory()->admin()->create();
    $path = makeXlsx([
        $this->header,
        ['Kebangsaan', 'mudah', 'Apa dasar negara Indonesia?', 'Pancasila', 'UUD', 'Bhinneka', 'NKRI', 'Garuda', 'A'],
    ]);

    try {
        $file = UploadedFile::fake()->createWithContent('soal.xlsx', (string) file_get_contents($path));

        $this->actingAs($admin);

        Livewire::test(ListQuestions::class)
            ->mountAction('import')
            ->assertActionMounted('import')
            ->set('file', $file)
            ->assertSet('preview.summary.valid', 1)
            ->call('confirmImport')
            ->assertRedirect(QuestionResource::getUrl('index'));
    } finally {
        @unlink($path);
    }

    expect(Question::query()->count())->toBe(1);
});

test('question template has required headers', function () {
    $path = storage_path('framework/testing/question-template-'.uniqid().'.xlsx');

    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }

    $this->service->writeTemplate($path);
    $preview = $this->service->preview($path);
    @unlink($path);

    expect($preview['error'])->toBeNull()
        ->and($preview['summary']['total'])->toBe(0);
});
