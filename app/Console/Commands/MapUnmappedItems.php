<?php

namespace App\Console\Commands;

use App\Models\RequestItem;
use App\Services\Items\ItemMasterService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MapUnmappedItems extends Command
{
    protected $signature = 'items:map-unmapped
                            {--dry-run : Show what would be mapped without actually updating}
                            {--limit= : Limit number of items to process}';

    protected $description = 'Auto-map request items yang belum ter-link ke master item';

    public function handle(ItemMasterService $itemMaster): int
    {
        $dryRun = $this->option('dry-run');
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;

        $this->info('Mencari request items yang belum ter-map...');

        $query = RequestItem::query()
            ->whereNull('item_id')
            ->whereNotNull('name_raw')
            ->where('name_raw', '!=', '')
            ->orderBy('id');

        if ($limit) {
            $query->limit($limit);
        }

        $unmappedItems = $query->get();

        if ($unmappedItems->isEmpty()) {
            $this->info('✓ Semua request items sudah ter-map ke master.');

            return self::SUCCESS;
        }

        $this->info("Ditemukan {$unmappedItems->count()} item belum ter-map.");
        if ($dryRun) {
            $this->warn('Mode DRY-RUN: tidak ada perubahan yang disimpan.');
        }

        $stats = [
            'exact' => 0,
            'alias' => 0,
            'similar' => 0,
            'created' => 0,
            'failed' => 0,
        ];

        $bar = $this->output->createProgressBar($unmappedItems->count());
        $bar->start();

        if ($dryRun) {
            DB::beginTransaction();
        }

        try {
            foreach ($unmappedItems as $reqItem) {
                try {
                    $result = $itemMaster->resolveOrCreate(
                        $reqItem->name_raw,
                        $reqItem->unit_id,
                        null,
                        $reqItem->spec
                    );

                    $stats[$result['matched_by']]++;

                    if (! $dryRun) {
                        $reqItem->update(['item_id' => $result['item']->id]);
                    }

                    if ($this->output->isVerbose()) {
                        $similarity = $result['similarity'] !== null ? " ({$result['similarity']}%)" : '';
                        $this->newLine();
                        $this->line("  [{$result['matched_by']}{$similarity}] #{$reqItem->id} '{$reqItem->name_raw}' → Item #{$result['item']->id} '{$result['item']->name}'");
                    }
                } catch (\Exception $e) {
                    $stats['failed']++;
                    if ($this->output->isVerbose()) {
                        $this->newLine();
                        $this->error("  FAILED #{$reqItem->id}: {$e->getMessage()}");
                    }
                }

                $bar->advance();
            }
        } finally {
            if ($dryRun) {
                DB::rollBack();
            }
        }

        $bar->finish();
        $this->newLine(2);

        $this->info('=== Hasil Mapping ===');
        $this->table(
            ['Match Type', 'Count'],
            [
                ['Exact (nama persis)', $stats['exact']],
                ['Alias (nama alternatif)', $stats['alias']],
                ['Similar (kemiripan 95%+)', $stats['similar']],
                ['Created (item baru)', $stats['created']],
                ['Failed (error)', $stats['failed']],
            ]
        );

        $total = array_sum($stats);
        $success = $total - $stats['failed'];

        if ($dryRun) {
            $this->warn("Mode DRY-RUN: {$success} item akan di-map jika dijalankan tanpa --dry-run.");
        } else {
            $this->info("✓ {$success} request items berhasil di-map ke master.");
            if ($stats['failed'] > 0) {
                $this->warn("⚠ {$stats['failed']} items gagal di-map. Jalankan dengan -v untuk detail error.");
            }
        }

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
