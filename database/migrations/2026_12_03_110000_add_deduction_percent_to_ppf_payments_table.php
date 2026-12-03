<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppf_payments', function (Blueprint $table) {
            // Признати трошоци во проценти; null значи дека нема одбиток.
            $table->decimal('deduction_percent', 5, 2)->nullable()->after('gross_income');
        });
    }

    public function down(): void
    {
        Schema::table('ppf_payments', function (Blueprint $table) {
            $table->dropColumn('deduction_percent');
        });
    }
};
