<?php

namespace App\Services\Import;

use App\Enums\QuestionDifficulty;
use App\Models\Category;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Support\QuestionHtmlSanitizer;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

class QuestionImportService
{
    public function __construct(
        private readonly XlsxReader $reader,
    ) {}

    /**
     * @return array{error: string|null, rows: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    public function preview(string $path): array
    {
        $rows = $this->reader->rows($path);

        if ($rows === []) {
            return $this->emptyPreview('File tidak memiliki data.');
        }

        $header = $this->headerMap($rows[0]->getCells());
        array_shift($rows);
        $required = ['kategori', 'tingkat', 'pertanyaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'opsi_e', 'kunci'];

        foreach ($required as $column) {
            if (! array_key_exists($column, $header)) {
                return $this->emptyPreview('Kolom wajib tidak ditemukan: '.$column.'.');
            }
        }

        $categories = Category::query()->get()->keyBy(fn (Category $category): string => mb_strtolower(trim($category->name)));

        $existingKeys = [];

        if ($categories->isNotEmpty()) {
            foreach (Question::query()->whereIn('category_id', $categories->pluck('id'))->get() as $question) {
                $existingKeys[$question->category_id.'|'.$this->normalizeBody($question->body)] = true;
            }
        }

        $processed = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            if ($this->isEmptyRow($row)) {
                continue;
            }

            $result = [
                'row' => $rowNumber,
                'category_name' => null,
                'category_id' => null,
                'difficulty' => null,
                'body' => null,
                'options' => [],
                'key' => null,
                'status' => 'failed',
                'reason' => null,
            ];

            $values = [];
            $typeError = false;

            foreach ($required as $column) {
                $cell = $row->getCells()[$header[$column]] ?? null;

                if (! $cell instanceof StringCell) {
                    $result['reason'] = ($cell instanceof EmptyCell || $cell === null)
                        ? 'Kolom '.$column.' wajib diisi.'
                        : 'Kolom '.$column.' harus berupa teks.';
                    $typeError = true;

                    break;
                }

                $value = trim($cell->getValue());
                $values[$column] = $value;

                if ($value === '') {
                    $result['reason'] = 'Kolom '.$column.' wajib diisi.';
                    $typeError = true;

                    break;
                }
            }

            if ($typeError) {
                $processed[] = $result;

                continue;
            }

            $result['category_name'] = $values['kategori'];
            $category = $categories->get(mb_strtolower($values['kategori']));

            if (! $category instanceof Category) {
                $result['reason'] = 'Kategori "'.$values['kategori'].'" belum terdaftar.';
                $processed[] = $result;

                continue;
            }

            $result['category_id'] = $category->getKey();

            $difficulty = $this->parseDifficulty($values['tingkat']);

            if (! $difficulty instanceof QuestionDifficulty) {
                $result['reason'] = 'Tingkat harus mudah, sedang, atau sulit.';
                $processed[] = $result;

                continue;
            }

            $result['difficulty'] = $difficulty->value;

            $key = strtoupper($values['kunci']);

            if (! in_array($key, ['A', 'B', 'C', 'D', 'E'], true)) {
                $result['reason'] = 'Kunci harus salah satu dari A, B, C, D, atau E.';
                $processed[] = $result;

                continue;
            }

            $result['key'] = $key;

            $options = [];

            foreach (['a', 'b', 'c', 'd', 'e'] as $letter) {
                $options[$letter] = $values['opsi_'.$letter];
            }

            $result['options'] = $options;
            $body = QuestionHtmlSanitizer::clean(nl2br(e($values['pertanyaan']), false));
            $result['body'] = $body;
            $duplicateKey = $category->getKey().'|'.$this->normalizeBody($body);

            if (isset($existingKeys[$duplicateKey])) {
                $result['status'] = 'duplicate';
                $result['reason'] = 'Soal duplikat (kategori dan pertanyaan sama sudah ada).';
                $processed[] = $result;

                continue;
            }

            $result['status'] = 'valid';
            $existingKeys[$duplicateKey] = true;
            $processed[] = $result;
        }

        return [
            'error' => null,
            'rows' => $processed,
            'summary' => $this->summary($processed),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{created: int}
     */
    public function import(array $rows): array
    {
        return DB::transaction(function () use ($rows): array {
            $created = 0;

            foreach ($rows as $row) {
                if (($row['status'] ?? null) !== 'valid') {
                    continue;
                }

                $categoryId = (int) ($row['category_id'] ?? 0);
                $category = Category::query()->find($categoryId);
                $difficulty = QuestionDifficulty::tryFrom((string) ($row['difficulty'] ?? ''));
                $body = QuestionHtmlSanitizer::clean((string) ($row['body'] ?? ''));
                $options = is_array($row['options'] ?? null) ? $row['options'] : [];
                $key = strtoupper((string) ($row['key'] ?? ''));

                if (! $category instanceof Category || ! $difficulty instanceof QuestionDifficulty || trim(strip_tags($body)) === '') {
                    continue;
                }

                if (! in_array($key, ['A', 'B', 'C', 'D', 'E'], true)) {
                    continue;
                }

                $validOptions = [];

                foreach (['a', 'b', 'c', 'd', 'e'] as $letter) {
                    $optionBody = trim((string) ($options[$letter] ?? ''));

                    if ($optionBody === '') {
                        continue 2;
                    }

                    $validOptions[$letter] = $optionBody;
                }

                $alreadyExists = Question::query()
                    ->where('category_id', $category->getKey())
                    ->get()
                    ->contains(fn (Question $question): bool => $this->normalizeBody($question->body) === $this->normalizeBody($body));

                if ($alreadyExists) {
                    continue;
                }

                $question = Question::query()->create([
                    'category_id' => $category->getKey(),
                    'difficulty' => $difficulty,
                    'body' => $body,
                    'image_path' => null,
                    'is_active' => true,
                ]);

                foreach ($validOptions as $letter => $optionBody) {
                    QuestionOption::query()->create([
                        'question_id' => $question->getKey(),
                        'body' => $optionBody,
                        'is_correct' => strtoupper($letter) === $key,
                    ]);
                }

                $created++;
            }

            return ['created' => $created];
        });
    }

    public function writeTemplate(string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        $bold = (new Style)->setFontBold();
        $text = (new Style)->setFormat('@');
        $headers = ['kategori', 'tingkat', 'pertanyaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'opsi_e', 'kunci'];
        $writer->addRow(Row::fromValuesWithStyles($headers, $bold));
        $writer->getCurrentSheet()->setColumnWidth(22, 1);
        $writer->getCurrentSheet()->setColumnWidth(16, 2);
        $writer->getCurrentSheet()->setColumnWidth(50, 3);

        for ($i = 4; $i <= 9; $i++) {
            $writer->getCurrentSheet()->setColumnWidth(28, $i);
        }

        $styles = array_fill(0, 9, $text);

        for ($i = 0; $i < 100; $i++) {
            $writer->addRow(Row::fromValuesWithStyles(array_fill(0, 9, ''), null, $styles));
        }

        $writer->close();
    }

    /**
     * @param  array<int, mixed>  $cells
     * @return array<string, int>
     */
    private function headerMap(array $cells): array
    {
        $map = [];

        foreach ($cells as $index => $cell) {
            if (! $cell instanceof StringCell) {
                continue;
            }

            $key = str_replace(' ', '_', mb_strtolower(trim($cell->getValue())));

            if ($key !== '' && ! array_key_exists($key, $map)) {
                $map[$key] = $index;
            }
        }

        return $map;
    }

    private function parseDifficulty(string $value): ?QuestionDifficulty
    {
        return match (mb_strtolower(trim($value))) {
            'mudah', 'easy' => QuestionDifficulty::Easy,
            'sedang', 'medium' => QuestionDifficulty::Medium,
            'sulit', 'hard' => QuestionDifficulty::Hard,
            default => null,
        };
    }

    private function normalizeBody(string $body): string
    {
        $plain = strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' ', $body));
        $plain = preg_replace('/\s+/u', ' ', $plain) ?? $plain;

        return mb_strtolower(trim($plain));
    }

    private function isEmptyRow(Row $row): bool
    {
        foreach ($row->getCells() as $cell) {
            if (! $cell instanceof EmptyCell) {
                $value = $cell->getValue();

                if (is_scalar($value) && trim((string) $value) !== '') {
                    return false;
                }

                if (! is_scalar($value) && $value !== null) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return array{error: string, rows: array<int, array<string, mixed>>, summary: array<string, int>}
     */
    private function emptyPreview(string $error): array
    {
        return [
            'error' => $error,
            'rows' => [],
            'summary' => $this->summary([]),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function summary(array $rows): array
    {
        $summary = ['total' => count($rows), 'valid' => 0, 'duplicate' => 0, 'failed' => 0];

        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? 'failed');

            if (array_key_exists($status, $summary)) {
                $summary[$status]++;
            }
        }

        return $summary;
    }
}
