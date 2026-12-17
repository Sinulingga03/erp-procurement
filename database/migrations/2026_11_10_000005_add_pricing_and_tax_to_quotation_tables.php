<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_revisions', function (Blueprint $table) {
            $table->enum('tax_mode', ['none', 'exclusive', 'inclusive'])->default('exclusive')->after('revision_reason');
            $table->foreignId('tax_rate_id')->nullable()->after('tax_mode')->constrained('tax_rates')->nullOnDelete();
            $table->decimal('tax_rate_snapshot', 5, 4)->default(0)->after('tax_rate_id'); // salinan tarif saat revisi dibuat
            $table->decimal('subtotal', 15, 2)->default(0)->after('tax_rate_snapshot');
            $table->decimal('tax_amount', 15, 2)->default(0)->after('subtotal');
            $table->decimal('total', 15, 2)->default(0)->after('tax_amount');
            $table->json('print_remark_columns')->nullable()->after('total'); // daftar kolom remark yang dicetak
            $table->foreignId('approved_by')->nullable()->after('print_remark_columns')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->text('return_reason')->nullable()->after('approved_at');
        });

        Schema::table('quotation_items', function (Blueprint $table) {
            $table->foreignId('request_item_id')->nullable()->after('quotation_revision_id')
                ->constrained('request_items')->nullOnDelete();
            $table->foreignId('price_option_id')->nullable()->after('request_item_id')
                ->constrained('price_options')->nullOnDelete();
            $table->decimal('markup_pct', 8, 2)->nullable()->after('unit_price'); // persen markup opsional
            $table->decimal('line_subtotal', 15, 2)->default(0)->after('total_price');
        });
    }

    public function down(): void
    {
        Schema::table('quotation_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('price_option_id');
            $table->dropConstrainedForeignId('request_item_id');
            $table->dropColumn(['markup_pct', 'line_subtotal']);
        });

        Schema::table('quotation_revisions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('tax_rate_id');
            $table->dropColumn([
                'tax_mode', 'tax_rate_id', 'tax_rate_snapshot',
                'subtotal', 'tax_amount', 'total', 'print_remark_columns',
                'approved_by', 'approved_at', 'return_reason',
            ]);
        });
    }
};
