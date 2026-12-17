<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            // ordered_by = nama pemesan (order by) dari PDF
            $table->string('ordered_by')->nullable()->after('vessel_id');

            // source_attachment_id = referensi ke berkas PDF asli
            $table->foreignId('source_attachment_id')->nullable()->after('ordered_by')
                ->constrained('attachments')->nullOnDelete();

            // extraction_status = status ekstraksi PDF (extracting|needs_review|in_pricing|submitted|returned|approved|sent|complete|cancelled)
            $table->enum('extraction_status', [
                'extracting', 'needs_review', 'in_pricing', 'submitted',
                'returned', 'approved', 'sent', 'complete', 'cancelled',
            ])->default('in_pricing')->after('source_attachment_id');

            // version = optimistic locking
            $table->unsignedInteger('version')->default(1)->after('extraction_status');
        });

        // UNIQUE constraint: nomor request unik per customer
        // Drop existing unique on request_number, replace with composite
        Schema::table('requests', function (Blueprint $table) {
            $table->dropUnique(['request_number']);
            $table->unique(['customer_id', 'request_number']);
        });
    }

    public function down(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'request_number']);
            $table->unique(['request_number']);
        });

        Schema::table('requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_attachment_id');
            $table->dropColumn(['ordered_by', 'source_attachment_id', 'extraction_status', 'version']);
        });
    }
};
