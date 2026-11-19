<?php

namespace App\Services;

use App\Models\Company;
use App\Models\DocumentCounter;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    public function generate(Company $company, string $type): string
    {
        $year = now()->year;

        return DB::transaction(function () use ($company, $type, $year) {
            $counter = DocumentCounter::where('company_id', $company->id)
                ->where('document_type', $type)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if (! $counter) {
                $counter = DocumentCounter::create([
                    'company_id'    => $company->id,
                    'document_type' => $type,
                    'year'          => $year,
                    'last_number'   => 0,
                ]);
            }

            $nextNumber = $counter->last_number + 1;
            $counter->update(['last_number' => $nextNumber]);

            $format = $company->numbering_formats[$type] ?? '{TYPE}/{CODE}/{YEAR}/{NUM:04d}';

            // Handle {NUM:04d} style formatting first before {NUM}
            if (preg_match('/\{NUM:(\d+)d\}/', $format, $matches)) {
                $pad = (int)$matches[1];
                $format = str_replace($matches[0], str_pad($nextNumber, $pad, '0', STR_PAD_LEFT), $format);
            }

            $replacements = [
                '{TYPE}' => strtoupper($type),
                '{CODE}' => $company->code,
                '{YEAR}' => (string)$year,
                '{NUM}'  => (string)$nextNumber,
            ];

            $number = $format;
            foreach ($replacements as $placeholder => $value) {
                $number = str_replace($placeholder, $value, $number);
            }

            return $number;
        });
    }

    public function preview(Company $company, string $type): string
    {
        $year = now()->year;
        $counter = DocumentCounter::where('company_id', $company->id)
            ->where('document_type', $type)
            ->where('year', $year)
            ->first();

        $nextNumber = ($counter ? $counter->last_number : 0) + 1;

        $format = $company->numbering_formats[$type] ?? '{TYPE}/{CODE}/{YEAR}/{NUM:04d}';

        $replacements = [
            '{TYPE}' => strtoupper($type),
            '{CODE}' => $company->code,
            '{YEAR}' => (string)$year,
        ];

        $number = $format;
        foreach ($replacements as $placeholder => $value) {
            $number = str_replace($placeholder, $value, $number);
        }

        if (preg_match('/\{NUM:(\d+)d\}/', $format, $matches)) {
            $pad = (int)$matches[1];
            $number = str_replace($matches[0], str_pad($nextNumber, $pad, '0', STR_PAD_LEFT), $number);
        }

        return $number;
    }

    public function initializeCounters(Company $company, int $year = null): void
    {
        $year = $year ?? now()->year;

        $types = [
            'request', 'quotation', 'quotation_revision', 'customer_po',
            'vendor_pr', 'vendor_quotation', 'vendor_quotation_revision',
            'vendor_po', 'vendor_invoice', 'tukar_faktur',
            'goods_receipt', 'delivery_order', 'customer_invoice', 'payment'
        ];

        foreach ($types as $type) {
            DocumentCounter::firstOrCreate([
                'company_id' => $company->id,
                'document_type' => $type,
                'year' => $year,
            ], ['last_number' => 0]);
        }
    }
}