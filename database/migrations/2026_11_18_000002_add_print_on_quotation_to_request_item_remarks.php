<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_item_remarks', function (Blueprint $table) {
            // Per-item print flag: does this item's remark value appear on quotation?
            $table->boolean('print_on_quotation')->default(true)->after('value');
        });
    }

    public function down(): void
    {
        Schema::table('request_item_remarks', function (Blueprint $table) {
            $table->dropColumn('print_on_quotation');
        });
    }
};
