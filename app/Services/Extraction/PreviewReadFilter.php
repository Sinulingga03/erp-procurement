<?php

namespace App\Services\Extraction;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Batas baca spreadsheet: hanya baris/kolom yang akan ditampilkan.
 * Mencegah file berukuran 1.048.576 baris menghabiskan memori saat preview.
 */
class PreviewReadFilter implements IReadFilter
{
    public function __construct(
        private int $maxRow = 500,
        private int $maxCol = 30,
    ) {
    }

    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        if ((int) $row > $this->maxRow) {
            return false;
        }

        return Coordinate::columnIndexFromString($columnAddress) <= $this->maxCol;
    }
}
