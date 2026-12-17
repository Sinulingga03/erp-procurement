<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Extend enum 'status' to include all workflow statuses from extraction_status.
     * Fixes "Data truncated" when setting approved/sent/complete on requests.status.
     */
    public function up(): void
    {
        DB::statement("
            ALTER TABLE `requests`
            MODIFY COLUMN `status` ENUM(
                'draft',
                'submitted',
                'in_quotation',
                'po_received',
                'completed',
                'cancelled',
                'extracting',
                'needs_review',
                'in_pricing',
                'returned',
                'approved',
                'sent',
                'complete'
            ) NOT NULL DEFAULT 'draft'
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE `requests`
            MODIFY COLUMN `status` ENUM(
                'draft',
                'submitted',
                'in_quotation',
                'po_received',
                'completed',
                'cancelled'
            ) NOT NULL DEFAULT 'draft'
        ");
    }
};
