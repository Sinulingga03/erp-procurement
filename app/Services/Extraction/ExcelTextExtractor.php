<?php

namespace App\Services\Extraction;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class ExcelTextExtractor
{
    /**
     * Ekstrak seluruh isi workbook menjadi teks baris-per-baris.
     *
     * Hanya dipakai sebagai teks mentah untuk log/audit (ExtractionRun::raw_output);
     * parsing terstruktur dilakukan oleh ExcelRequestParser.
     */
    public function extract(string $filePath): string
    {
        if (! file_exists($filePath)) {
            throw new RuntimeException("File not found: {$filePath}");
        }

        $spreadsheet = IOFactory::load($filePath);
        $spreadsheet->setActiveSheetIndex(0);

        $sheet = $this->pickContentSheet($spreadsheet);

        $highestRow = $sheet->getHighestDataRow();
        $highestCol = $sheet->getHighestDataColumn();

        $lines = [];

        for ($row = 1; $row <= $highestRow; $row++) {
            $cells = [];

            foreach ($sheet->getColumnIterator('A', $highestCol) as $column) {
                $cell = $sheet->getCell($column->getColumnIndex().$row);
                $val = $this->displayValue($cell);
                if ($val !== '') {
                    $cells[] = $val;
                }
            }

            if ($cells !== []) {
                $lines[] = implode('  ', $cells);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Workbook requestion biasanya punya sheet petunjuk (MAPPING / COVER) di depan
     * dan sheet data di belakang. Pilih sheet dengan isi sel terbanyak, bukan
     * sekadar sheet aktif, supaya teks mentah tidak kosong.
     */
    private function pickContentSheet(Spreadsheet $spreadsheet): Worksheet
    {
        $best = $spreadsheet->getSheet(0);
        $bestScore = -1;

        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $score = 0;
            $limitRow = min($sheet->getHighestDataRow(), 200);
            $limitCol = $sheet->getHighestDataColumn();

            for ($row = 1; $row <= $limitRow; $row++) {
                foreach ($sheet->getColumnIterator('A', $limitCol) as $column) {
                    $value = $sheet->getCell($column->getColumnIndex().$row)->getValue();
                    if ($value !== null && $value !== '') {
                        $score++;
                    }
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $sheet;
            }
        }

        return $best;
    }

    private function displayValue(Cell $cell): string
    {
        $value = $cell->getCalculatedValue();

        if ($value === null || $value === '') {
            return '';
        }

        if (ExcelDate::isDateTime($cell) && is_numeric($value)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('d/m/Y');
            } catch (\Throwable) {
                // fallback ke nilai mentah
            }
        }

        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        if (is_numeric($value)) {
            $float = (float) $value;

            return rtrim(rtrim(number_format($float, 4, '.', ''), '0'), '.');
        }

        return trim(preg_replace('/\s+/', ' ', (string) $value));
    }
}
