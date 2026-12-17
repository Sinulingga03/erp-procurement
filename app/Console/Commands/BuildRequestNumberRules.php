<?php

namespace App\Console\Commands;

use App\Models\Request;
use App\Models\RequestNumberRule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BuildRequestNumberRules extends Command
{
    protected $signature = 'requests:build-number-rules {--dry-run : Hanya tampilkan agregat; database tidak diubah}';

    protected $description = 'Bangun aturan nomor request dari pasangan company/vessel yang terverifikasi pada request historis';

    public function handle(): int
    {
        $groups = Request::query()
            ->whereNotNull('customer_id')
            ->whereNotNull('vessel_id')
            ->whereNotNull('request_number')
            ->select('customer_id', 'vessel_id', DB::raw('COUNT(*) as evidence_count'))
            ->groupBy('customer_id', 'vessel_id')
            ->get();

        $written = 0;
        foreach ($groups as $group) {
            $customerCode = DB::table('customers')->where('id', $group->customer_id)->value('code');
            $vesselCode = DB::table('vessels')->where('id', $group->vessel_id)->value('code');
            if (! $customerCode || ! $vesselCode) {
                $this->warn("Lewati customer_id={$group->customer_id}, vessel_id={$group->vessel_id}: kode master kosong.");

                continue;
            }

            $confidence = min(0.99, 0.70 + (0.05 * max(0, (int) $group->evidence_count - 1)));
            $values = [
                'customer_id' => $group->customer_id,
                'vessel_id' => $group->vessel_id,
                'confidence' => $confidence,
                'evidence_count' => $group->evidence_count,
                'source' => 'verified_request_history',
                'notes' => 'Dihasilkan dari request tersimpan; verifikasi kode format sebelum aktivasi.',
                'is_active' => false,
                'updated_at' => now(),
            ];

            $this->line(sprintf('%s/%s customer=%d vessel=%d evidence=%d confidence=%.2f', $customerCode, $vesselCode, $group->customer_id, $group->vessel_id, $group->evidence_count, $confidence));
            if (! $this->option('dry-run')) {
                RequestNumberRule::updateOrCreate(
                    ['company_code' => $customerCode, 'vessel_code' => $vesselCode],
                    $values + ['format_key' => 'COMPANY_VESSEL', 'created_at' => now()]
                );
                $written++;
            }
        }

        $this->info($this->option('dry-run') ? 'Dry-run: tidak ada data ditulis.' : "{$written} aturan ditulis nonaktif untuk review.");

        return self::SUCCESS;
    }
}
