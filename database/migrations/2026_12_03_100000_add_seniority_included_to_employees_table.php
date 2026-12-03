<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Кај увезена плата минатиот труд е веќе во износот; пресметката
            // не смее да го додаде уште еднаш. Постоечките остануваат false.
            $table->boolean('seniority_included')->default(false)->after('prior_service_months');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('seniority_included');
        });
    }
};
