<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('approval_limit');
        });

        // Akun approver yang sudah ada tetap bisa menyetujui semua nominal
        // sampai admin mempersempit wewenangnya di Kelola User.
        DB::table('users')
            ->whereIn('id', function ($q) {
                $q->select('model_id')
                    ->from('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereIn('roles.name', ['super-admin', 'admin-procurement', 'manajemen-purchasing']);
            })
            ->update(['approval_tier' => 'all']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('approval_limit', 15, 2)->nullable()->after('approval_tier');
        });
    }
};
