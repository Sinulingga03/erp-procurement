<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('requests', 'unique_request_key')) {
            return;
        }

        Schema::table('requests', function (Blueprint $table) {
            $table->string('unique_request_key', 255)->nullable()->after('request_number');
        });

        // backfill existing rows where customer_id is set
        $rows = DB::table('requests')
            ->whereNotNull('customer_id')
            ->whereNotNull('request_number')
            ->get(['id', 'customer_id', 'request_number']);

        foreach ($rows as $row) {
            DB::table('requests')
                ->where('id', $row->id)
                ->update(['unique_request_key' => $row->customer_id . ':' . $row->request_number]);
        }

        Schema::table('requests', function (Blueprint $table) {
            $table->unique('unique_request_key');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('requests', 'unique_request_key')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->dropUnique('requests_unique_request_key_unique');
                $table->dropColumn('unique_request_key');
            });
        }
    }
};