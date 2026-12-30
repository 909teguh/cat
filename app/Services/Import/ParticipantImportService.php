<?php

namespace App\Services\Import;

use App\Models\Participant;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

class ParticipantImportService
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

        if (! array_key_exists('nip', $header) || ! array_key_exists('nama', $header)) {
            return $this->emptyPreview('Kolom wajib tidak ditemukan. Gunakan kolom NIP dan Nama.');
        }

        $processed = [];
        $seenNips = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            if ($this->isEmptyRow($row)) {
                continue;
            }

            $cells = $row->getCells();
            $nipCell = $cells[$header['nip']] ?? null;
            $nameCell = $cells[$header['nama']] ?? null;

            $result = [
                'row' => $rowNumber,
                'nip' => null,
                'name' => null,
                'status' => 'failed',
                'reason' => null,
                'existing_name' => null,
            ];

            if (! $nipCell instanceof StringCell) {
                $result['reason'] = $nipCell instanceof EmptyCell || $nipCell === null
                    ? 'NIP wajib diisi.'
                    : 'NIP harus berupa sel teks 18 digit, bukan sel angka atau rumus.';
                $processed[] = $result;

                continue;
            }

            $nip = trim($nipCell->getValue());
            $result['nip'] = $nip;

            if (! $nameCell instanceof StringCell) {
                $result['reason'] = $nameCell instanceof EmptyCell || $nameCell === null
                    ? 'Nama wajib diisi.'
                    : 'Nama harus berupa teks.';
                $processed[] = $result;

                continue;
            }

            $name = trim($nameCell->getValue());
            $result['name'] = $name;

            if (preg_match('/^\d{18}$/', $nip) !== 1) {
                $result['reason'] = 'NIP harus terdiri dari tepat 18 digit angka.';
                $processed[] = $result;

                continue;
            }

            if ($name === '') {
                $result['reason'] = 'Nama wajib diisi.';
                $processed[] = $result;

                continue;
            }

            if (mb_strlen($name) > 255) {
                $result['reason'] = 'Nama maksimal 255 karakter.';
                $processed[] = $result;

                continue;
            }

            if (isset($seenNips[$nip])) {
                $result['status'] = 'duplicate';
                $result['reason'] = 'NIP duplikat di dalam file (sudah ada pada baris '.$seenNips[$nip].').';
                $processed[] = $result;

                continue;
            }

            $seenNips[$nip] = $rowNumber;

            $existing = Participant::query()->where('nip', $nip)->first();

            if ($existing instanceof Participant) {
                if (trim($existing->name) === $name) {
                    $result['status'] = 'unchanged';
                    $result['reason'] = 'NIP sudah terdaftar dengan nama yang sama.';
                } else {
                    $result['status'] = 'name_change';
                    $result['existing_name'] = $existing->name;
                    $result['reason'] = 'Nama akan diubah dari "'.$existing->name.'" menjadi "'.$name.'".';
                }
            } else {
                $result['status'] = 'valid';
            }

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
     * @return array{created: int, updated: int}
     */
    public function import(array $rows, bool $applyNameChanges): array
    {
        return DB::transaction(function () use ($rows, $applyNameChanges): array {
            $created = 0;
            $updated = 0;

            foreach ($rows as $row) {
                $nip = (string) ($row['nip'] ?? '');
                $name = trim((string) ($row['name'] ?? ''));

                if (preg_match('/^\d{18}$/', $nip) !== 1 || $name === '') {
                    continue;
                }

                if (($row['status'] ?? null) === 'valid') {
                    $participant = Participant::query()->firstOrCreate(
                        ['nip' => $nip],
                        ['name' => $name],
                    );

                    if ($participant->wasRecentlyCreated) {
                        $created++;
                    }
                }

                if (($row['status'] ?? null) === 'name_change' && $applyNameChanges) {
                    $participant = Participant::query()->where('nip', $nip)->first();

                    if ($participant instanceof Participant && $participant->name !== $name) {
                        $participant->update(['name' => $name]);
                        $updated++;
                    }
                }
            }

            return ['created' => $created, 'updated' => $updated];
        });
    }

    public function writeTemplate(string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        $bold = (new Style)->setFontBold();
        $text = (new Style)->setFormat('@');
        $writer->addRow(Row::fromValuesWithStyles(['NIP', 'Nama'], $bold, [0 => $text]));
        $writer->getCurrentSheet()->setColumnWidth(24, 1);
        $writer->getCurrentSheet()->setColumnWidth(40, 2);

        for ($i = 0; $i < 200; $i++) {
            $writer->addRow(Row::fromValuesWithStyles(['', ''], null, [0 => $text, 1 => $text]));
        }

        $writer->close();
    }

    /**
     * @param  array<int, Cell>  $cells
     * @return array<string, int>
     */
    private function headerMap(array $cells): array
    {
        $map = [];

        foreach ($cells as $index => $cell) {
            if (! $cell instanceof StringCell) {
                continue;
            }

            $key = mb_strtolower(trim($cell->getValue()));

            if ($key !== '' && ! array_key_exists($key, $map)) {
                $map[$key] = $index;
            }
        }

        return $map;
    }

    private function isEmptyRow(Row $row): bool
    {
        foreach ($row->getCells() as $cell) {
            if ($cell instanceof EmptyCell) {
                continue;
            }

            $value = $cell->getValue();

            if (is_scalar($value)) {
                if (trim((string) $value) !== '') {
                    return false;
                }
            } elseif ($value !== null) {
                return false;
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
        $summary = [
            'total' => count($rows),
            'valid' => 0,
            'name_change' => 0,
            'unchanged' => 0,
            'duplicate' => 0,
            'failed' => 0,
        ];

        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? 'failed');

            if (array_key_exists($status, $summary)) {
                $summary[$status]++;
            }
        }

        return $summary;
    }
}
