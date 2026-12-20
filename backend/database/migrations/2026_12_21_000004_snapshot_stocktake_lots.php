<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('CT_PHIEU_KIEM_KE', function (Blueprint $table) {
            $table->char('DauVetLo', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('CT_PHIEU_KIEM_KE', function (Blueprint $table) {
            $table->dropColumn('DauVetLo');
        });
    }
};
