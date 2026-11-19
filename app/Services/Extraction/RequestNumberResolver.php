<?php

namespace App\Services\Extraction;

use App\Models\Customer;
use App\Models\RequestNumberRule;
use App\Models\Vessel;

/**
 * Membaca nomor PR/Requisition untuk mendapatkan kode perusahaan (owner)
 * dan kode kapal, lalu menerjemahkannya ke customer_id & vessel_id.
 *
 * Hasil ditambah:
 *  - source: 'rule' | 'vessel_master' | 'customer_master' | 'ambiguous_dst' | 'none'
 *  - confidence: 0.00–1.00
 *  - needs_confirmation: true bila confidence < 0.90 atau aturan ambigu
 *  - rule_id: ID aturan yang dipakai (jika ada)
 *  - evidence_count: jumlah bukti historis (dari aturan)
 */
class RequestNumberResolver
{
    private const PREFIXES = ['PR', 'REQ', 'REQN', 'MR', 'REQUISITION', 'REQUEST'];
    private const LEGAL_PREFIXES = ['PT', 'CV', 'UD', 'PD', 'PT.', 'CV.'];

    private ?array $customerCodes = null;
    private ?array $vesselCodes   = null;

    /**
     * @return array{
     *   customer_id: int|null,
     *   vessel_id: int|null,
     *   company_code: string|null,
     *   vessel_code: string|null,
     *   source: string|null,
     *   confidence: float,
     *   needs_confirmation: bool,
     *   rule_id: int|null,
     *   evidence_count: int,
     * }
     */
    public function resolve(?string $requestNumber): array
    {
        $empty = [
            'customer_id'          => null,
            'vessel_id'            => null,
            'company_code'         => null,
            'vessel_code'          => null,
            'source'               => 'none',
            'confidence'           => 0.0,
            'needs_confirmation'   => true,
            'rule_id'              => null,
            'evidence_count'       => 0,
        ];

        if ($this->isAmbiguousDstNumber($requestNumber)) {
            return array_merge($empty, ['source' => 'ambiguous_dst', 'needs_confirmation' => true]);
        }

        $segments = $this->segments($requestNumber);
        if ($segments === []) {
            return $empty;
        }

        [$companyCode, $vesselCode] = $this->splitCodes($segments);

        // 0) Aturan prefix: kode di segmen pertama (mis. TN-001-102-D, SAP-...) menandai kapal/perusahaan
        // walau sisa segmen tidak mengikuti pola company/vessel.
        $prefixRule = RequestNumberRule::where('company_code', $segments[0])
            ->whereNull('vessel_code')
            ->where('is_active', true)
            ->first();

        if ($prefixRule !== null && $prefixRule->vessel_id !== null) {
            $prefixVesselId = (int) $prefixRule->vessel_id;

            return [
                'customer_id'        => $prefixRule->customer_id
                    ?: Vessel::whereKey($prefixVesselId)->value('customer_id'),
                'vessel_id'          => $prefixVesselId,
                'company_code'       => $segments[0],
                'vessel_code'        => Vessel::whereKey($prefixVesselId)->value('code'),
                'source'             => 'rule',
                'confidence'         => round((float) $prefixRule->confidence, 2),
                'needs_confirmation' => (float) $prefixRule->confidence < 0.90,
                'rule_id'            => $prefixRule->id,
                'evidence_count'     => $prefixRule->evidence_count,
            ];
        }

        // 1) Aturan eksplisit dari tabel request_number_rules (company_code + vessel_code)
        $exactRule = null;
        if ($companyCode !== null && $vesselCode !== null) {
            $exactRule = RequestNumberRule::where('company_code', $companyCode)
                ->where('vessel_code', $vesselCode)
                ->where('is_active', true)
                ->first();
        }

        // 2) Aturan per company_code saja (vessel_code null)
        $companyRule = null;
        if ($companyCode !== null) {
            $companyRule = RequestNumberRule::where('company_code', $companyCode)
                ->whereNull('vessel_code')
                ->where('is_active', true)
                ->first();
        }

        $customerId = null;
        $vesselId   = null;
        $confidence = 0.0;
        $source     = 'none';
        $ruleId     = null;
        $evidence   = 0;

        // Coba exact rule
        if ($exactRule !== null) {
            $customerId = $exactRule->customer_id;
            $vesselId   = $exactRule->vessel_id;
            $confidence = (float) $exactRule->confidence;
            $source     = 'rule';
            $ruleId     = $exactRule->id;
            $evidence   = $exactRule->evidence_count;
        }
        // Fallback: company rule → customer_id diketahui, vessel di-resolve dari master
        elseif ($companyRule !== null) {
            $customerId = $companyRule->customer_id;
            $vesselId   = $vesselCode !== null ? $this->vesselId($vesselCode) : null;
            $confidence = (float) $companyRule->confidence;
            $source     = 'rule';
            $ruleId     = $companyRule->id;
            $evidence   = $companyRule->evidence_count;
        }

        // 3) Master vessel code → vessel_id + customer via vessel
        if ($vesselId === null && $vesselCode !== null) {
            $vesselId = $this->vesselId($vesselCode);
            if ($vesselId !== null) {
                $customerId ??= Vessel::whereKey($vesselId)->value('customer_id');
                if ($source === 'none') {
                    $confidence = 0.85;
                    $source     = 'vessel_master';
                    $evidence   = 1;
                }
            }
        }

        // 4) Kode kapal bisa berada di posisi companyCode bila segmen kapal tidak ada
        if ($vesselId === null && $companyCode !== null) {
            $vesselId = $this->vesselId($companyCode);
            if ($vesselId !== null) {
                $vesselCode = $companyCode;
                $companyCode = null;
                $customerId ??= Vessel::whereKey($vesselId)->value('customer_id');
                if ($source === 'none') {
                    $confidence = 0.85;
                    $source     = 'vessel_master';
                    $evidence   = 1;
                }
            }
        }

        // 5) Cari segmen apa pun yang cocok master vessel
        if ($vesselId === null) {
            foreach ($segments as $segment) {
                $candidate = $this->vesselId($segment);
                if ($candidate !== null) {
                    $vesselId   = $candidate;
                    $vesselCode = $segment;
                    $customerId ??= Vessel::whereKey($candidate)->value('customer_id');
                    if ($source === 'none') {
                        $confidence = 0.80;
                        $source     = 'vessel_master';
                        $evidence   = 1;
                    }
                    break;
                }
            }
        }

        // 6) Master customer code
        if ($customerId === null && $companyCode !== null) {
            $customerId = $this->customerId($companyCode);
            if ($customerId !== null && $source === 'none') {
                $confidence = 0.75;
                $source     = 'customer_master';
                $evidence   = 1;
            }
        }

        if ($customerId === null) {
            foreach ($segments as $segment) {
                $candidate = $this->customerId($segment);
                if ($candidate !== null) {
                    $customerId   = $candidate;
                    $companyCode ??= $segment;
                    if ($source === 'none') {
                        $confidence = 0.70;
                        $source     = 'customer_master';
                        $evidence   = 1;
                    }
                    break;
                }
            }
        }

        if ($customerId === null && $vesselId === null) {
            return $empty;
        }

        // Konfirmasi eksplisit dibutuhkan bila confidence < 0.90 atau tidak ada aturan
        $needsConfirmation = $confidence < 0.90 || $source === 'none';

        return [
            'customer_id'        => $customerId,
            'vessel_id'          => $vesselId,
            'company_code'       => $companyCode,
            'vessel_code'        => $vesselCode,
            'source'             => $source,
            'confidence'         => round($confidence, 2),
            'needs_confirmation' => $needsConfirmation,
            'rule_id'            => $ruleId,
            'evidence_count'     => $evidence,
        ];
    }

    private function isAmbiguousDstNumber(?string $number): bool
    {
        $tokens = array_values(array_filter(
            preg_split('/[^A-Z0-9]+/', strtoupper(trim((string) $number))) ?: [],
            fn (string $token) => $token !== ''
        ));

        return count($tokens) >= 4
            && ctype_digit($tokens[0])
            && $tokens[1] === 'DST'
            && in_array($tokens[2], ['SCAT', 'SX'], true);
    }

    private function segments(?string $requestNumber): array
    {
        if ($requestNumber === null) {
            return [];
        }

        $normalized = strtoupper(trim($requestNumber));
        if ($normalized === '') {
            return [];
        }

        $tokens = array_values(array_filter(
            preg_split('/[^A-Z0-9]+/', $normalized) ?: [],
            fn (string $token) => $token !== ''
        ));

        if ($tokens === []) {
            return [];
        }

        if (in_array($tokens[0], self::PREFIXES, true)) {
            array_shift($tokens);
        }

        $count = count($tokens);
        if ($count >= 1 && preg_match('/^\d{3,}$/', $tokens[$count - 1])) {
            array_pop($tokens);
        }
        if ($count >= 2 && isset($tokens[count($tokens) - 1]) && preg_match('/^\d{4}$/', $tokens[count($tokens) - 1])) {
            array_pop($tokens);
        } elseif (isset($tokens[count($tokens) - 1]) && preg_match('/^\d{2}$/', $tokens[count($tokens) - 1])) {
            array_pop($tokens);
        }
        if (isset($tokens[count($tokens) - 1])
            && preg_match('/^\d{1,2}$/', $tokens[count($tokens) - 1])
            && (int) $tokens[count($tokens) - 1] >= 1
            && (int) $tokens[count($tokens) - 1] <= 12) {
            array_pop($tokens);
        }

        return array_values($tokens);
    }

    private function splitCodes(array $segments): array
    {
        $segments = array_values(array_filter(
            $segments,
            fn (string $segment) => ! in_array($segment, self::PREFIXES, true)
        ));

        if ($segments === []) {
            return [null, null];
        }

        if (count($segments) === 1) {
            return [$segments[0], null];
        }

        $vessel = array_pop($segments);
        $company = array_pop($segments);

        return [$company, $vessel];
    }

    private function vesselId(?string $code): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }

        $this->vesselCodes ??= $this->buildVesselCodes();

        return $this->vesselCodes[$this->normalize($code)] ?? null;
    }

    private function customerId(?string $code): ?int
    {
        if ($code === null || $code === '') {
            return null;
        }

        $this->customerCodes ??= $this->buildCustomerCodes();

        return $this->customerCodes[$this->normalize($code)] ?? null;
    }

    /** @return array<string, int> */
    private function buildVesselCodes(): array
    {
        $map = [];
        $nameCandidates = [];

        foreach (Vessel::query()->get(['id', 'code', 'name']) as $vessel) {
            if ($vessel->code) {
                $map[$this->normalize($vessel->code)] = $vessel->id;
            }

            if ($vessel->name && preg_match('/\b(\d{2,4})\b/', $vessel->name, $m)) {
                $map[$m[1]] ??= $vessel->id;
            }

            if (! $vessel->name) {
                continue;
            }

            // Nama lengkap + kata unik (mis. "SAPPHIRE" → NMS SAPPHIRE) agar nomor
            // yang memakai nama kapal, bukan kode, tetap ter-resolve.
            $nameCandidates[$this->normalize($vessel->name)][] = $vessel->id;

            foreach (preg_split('/[^A-Za-z0-9]+/', strtoupper($vessel->name)) ?: [] as $word) {
                if (strlen($word) >= 5) {
                    $nameCandidates[$word][] = $vessel->id;
                }
            }
        }

        foreach ($nameCandidates as $key => $ids) {
            $ids = array_values(array_unique($ids));
            if ($key !== '' && count($ids) === 1) {
                $map[$key] ??= $ids[0];
            }
        }

        return $map;
    }

    /** @return array<string, int> */
    private function buildCustomerCodes(): array
    {
        $map = [];

        foreach (Customer::query()->get(['id', 'code', 'name']) as $customer) {
            if ($customer->code) {
                $map[$this->normalize($customer->code)] = $customer->id;
            }

            $initials = $this->initials($customer->name);
            if ($initials !== '') {
                $map[$initials] ??= $customer->id;
            }
        }

        return $map;
    }

    private function initials(?string $name): string
    {
        if (! $name) {
            return '';
        }

        $cleaned = preg_replace('/[^A-Za-z0-9 ]/', ' ', $name) ?? '';
        $words = array_values(array_filter(preg_split('/\s+/', trim($cleaned)) ?: [], fn ($w) => $w !== ''));

        while ($words !== [] && in_array(strtoupper($words[0]), self::LEGAL_PREFIXES, true)) {
            array_shift($words);
        }

        $initials = '';
        foreach ($words as $word) {
            $initials .= strtoupper($word[0]);
        }

        return $initials;
    }

    private function normalize(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $value) ?? '');
    }
}
