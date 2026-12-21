<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('CHI_TIET_ORDER', fn (Blueprint $t) => $t->unsignedInteger('PhienBan')->default(1));
        Schema::table('PHIEU_KHIEU_NAI', function (Blueprint $t) {
            $t->string('SoBanLucNhan')->nullable();
            $t->string('KhuVucLucNhan')->nullable();
        });
        Schema::table('KHUYEN_MAI', fn (Blueprint $t) => $t->decimal('DonToiThieu', 18, 2)->default(0));
        Schema::table('BAO_CAO_CUOI_CA', fn (Blueprint $t) => $t->string('DauVetThu', 64)->nullable());
    }

    public function down(): void
    {
        Schema::table('BAO_CAO_CUOI_CA', fn (Blueprint $t) => $t->dropColumn('DauVetThu'));
        Schema::table('KHUYEN_MAI', fn (Blueprint $t) => $t->dropColumn('DonToiThieu'));
        Schema::table('PHIEU_KHIEU_NAI', fn (Blueprint $t) => $t->dropColumn(['SoBanLucNhan','KhuVucLucNhan']));
        Schema::table('CHI_TIET_ORDER', fn (Blueprint $t) => $t->dropColumn('PhienBan'));
    }
};
