<?php

namespace App\Services\Extraction;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Validasi isi file spreadsheet sebelum diparse:
 *  - ekstensi harus cocok dengan tanda tangan file (ZIP untuk XLSX, OLE2 untuk XLS)
 *  - file macro (.xlsm) dan file yang menyamar ditolak
 *  - ukuran dan jumlah baris dibatasi agar parser tidak kehabisan memori
 */
class SpreadsheetGuard
{
    public const MAX_BYTES = 10 * 1024 * 1024;   // 10 MB

    public const MAX_ROWS = 5000;

    public const MAX_COLS = 100;

    public function assertValid(UploadedFile $file): void
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if (! in_array($ext, ['xlsx', 'xls'], true)) {
            throw ValidationException::withMessages([
                'file' => 'Hanya file XLSX atau XLS yang diterima.',
            ]);
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'Ukuran file melebihi 10 MB.',
            ]);
        }

        $path = $file->getRealPath();
        $handle = fopen($path, 'rb');
        $signature = $handle ? fread($handle, 8) : '';
        if ($handle) {
            fclose($handle);
        }

        if ($ext === 'xlsx') {
            if (! str_starts_with($signature, "PK\x03\x04")) {
                throw ValidationException::withMessages([
                    'file' => 'File .xlsx tidak valid (bukan arsip ZIP/OOXML).',
                ]);
            }
            if ($this->containsMacro($path)) {
                throw ValidationException::withMessages([
                    'file' => 'File berisi macro (VBA). Simpan ulang sebagai .xlsx tanpa macro.',
                ]);
            }
        }

        if ($ext === 'xls') {
            if (! str_starts_with($signature, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
                throw ValidationException::withMessages([
                    'file' => 'File .xls tidak valid (bukan format OLE2/BIFF).',
                ]);
            }
        }

        $this->assertShape($path, $ext);
    }

    private function containsMacro(string $path): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            throw ValidationException::withMessages([
                'file' => 'File .xlsx tidak dapat diverifikasi keamanannya di server ini.',
            ]);
        }

        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([
                'file' => 'File .xlsx rusak atau tidak dapat dibuka.',
            ]);
        }

        $hasMacro = $zip->locateName('xl/vbaProject.bin') !== false;
        $zip->close();

        return $hasMacro;
    }

    private function assertShape(string $path, string $ext): void
    {
        try {
            $reader = IOFactory::createReader($ext === 'xlsx' ? 'Xlsx' : 'Xls');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
        } catch (\Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'file' => 'Workbook tidak dapat dibaca. Periksa bahwa file tidak rusak dan tidak dilindungi kata sandi.',
            ]);
        }

        $sheet = $spreadsheet->getActiveSheet();
        if ($sheet->getHighestRow() > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => 'Jumlah baris melebihi batas '.self::MAX_ROWS.'.',
            ]);
        }

        $colIndex = Coordinate::columnIndexFromString($sheet->getHighestColumn());
        if ($colIndex > self::MAX_COLS) {
            throw ValidationException::withMessages([
                'file' => 'Jumlah kolom melebihi batas '.self::MAX_COLS.'.',
            ]);
        }

        $spreadsheet->disconnectWorksheets();
    }
}
