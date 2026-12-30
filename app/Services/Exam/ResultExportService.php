<?php

namespace App\Services\Exam;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

class ResultExportService
{
    /**
     * @param  array{categories: array<int, array{id: int, name: string}>, rows: array<int, array<string, mixed>>, total_enrolled: int, submitted: int}  $result
     */
    public function write(string $path, array $result, bool $includeSession): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        $bold = (new Style)->setFontBold();
        $text = (new Style)->setFormat('@');
        $headers = ['Peringkat', 'NIP', 'Nama'];

        if ($includeSession) {
            $headers[] = 'Sesi';
        }

        $headers[] = 'Skor Total';

        foreach ($result['categories'] as $category) {
            $headers[] = $category['name'];
        }

        array_push($headers, 'Status Lulus', 'Waktu Submit');

        $writer->addRow(new Row(array_map(
            fn (string $header): Cell => new StringCell($header, $bold),
            $headers,
        )));

        foreach ($result['rows'] as $row) {
            $values = [
                $row['rank'],
                $row['nip'],
                $row['name'],
            ];

            if ($includeSession) {
                $values[] = $row['session_name'];
            }

            $values[] = (float) $row['score'];

            foreach ($result['categories'] as $category) {
                $values[] = (float) ($row['category_scores'][$category['id']] ?? 0);
            }

            $values[] = $row['passed'] ? 'Lulus' : 'Tidak lulus';
            $values[] = $row['submitted_at']?->format('Y-m-d H:i:s') ?? '';

            $writer->addRow(new Row(array_map(
                fn (mixed $value): Cell => is_string($value)
                    ? new StringCell($value, $text)
                    : Cell::fromValue($value),
                $values,
            )));
        }

        $writer->close();
    }
}
