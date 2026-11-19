<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_number_rules', function (Blueprint $table) {
            $table->id();
            $table->string('format_key', 50)->index();       // PR_COMPANY_VESSEL
            $table->string('company_code', 30)->nullable();
            $table->string('vessel_code', 30)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->foreignId('vessel_id')->nullable()->constrained('vessels');
            $table->decimal('confidence', 5, 2)->default(0.90);
            $table->unsignedInteger('evidence_count')->default(0);
            $table->string('source', 50)->default('historical_do');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_code', 'vessel_code'], 'request_number_rules_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_number_rules');
    }
};
