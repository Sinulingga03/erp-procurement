<?php

namespace Database\Seeders;

use App\Models\Request as RequestModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TruncateRequestData extends Seeder
{
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        // Polymorphic tables -> requests
        DB::table('attachments')->where('attachable_type', RequestModel::class)->delete();
        DB::table('status_histories')->where('model_type', RequestModel::class)->delete();

        // Children of quotations
        DB::table('quotation_revisions')->truncate();
        DB::table('quotation_items')->truncate();

        // quotations (RESTRICT from requests)
        DB::table('quotations')->truncate();

        // customer_pos (RESTRICT from quotations)
        DB::table('customer_pos')->truncate();

        // audit_logs (RESTRICT from requests)
        DB::table('audit_logs')->whereNotNull('request_id')->delete();

        // Children of request_items
        DB::table('request_item_remarks')->truncate();
        DB::table('price_options')->truncate();

        // request_items / remark columns / extraction runs (CASCADE from requests)
        DB::table('request_items')->truncate();
        DB::table('request_remark_columns')->truncate();
        DB::table('extraction_runs')->truncate();

        // requests, including soft-deleted rows
        RequestModel::query()->forceDelete();

        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->command?->info('Semua data request & turunannya dibersihkan.');
    }
}
