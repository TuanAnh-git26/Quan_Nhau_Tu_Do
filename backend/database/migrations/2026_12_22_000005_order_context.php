<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('PHIEU_ORDER', function (Blueprint $t) {
            $t->unsignedBigInteger('MaCSLap')->nullable()->index();
            $t->unsignedBigInteger('MaDatBan')->nullable()->index();
        });
        Schema::table('CHI_TIET_ORDER', function (Blueprint $t) {
            $t->boolean('ChuaGui')->default(false);
            $t->string('NoiNhan', 10)->nullable();
        });
        Schema::table('PHIEU_XUAT_KHO', function (Blueprint $t) {
            $t->unsignedBigInteger('MaCTOrder')->nullable()->index();
        });

        // Chỉ điền cột mới theo liên kết hiện có. Không suy đoán lịch đặt của order cũ.
        DB::statement('UPDATE PHIEU_ORDER o JOIN BAN b ON b.MaBan=o.MaBan
            JOIN KHU_VUC k ON k.MaKV=b.MaKV SET o.MaCSLap=k.MaCS WHERE o.MaCSLap IS NULL');
        DB::statement("UPDATE CHI_TIET_ORDER c JOIN PHIEU_ORDER o ON o.MaOrder=c.MaOrder
            JOIN MON m ON c.MaMon=m.MaMon JOIN DANH_MUC_MON d ON d.MaDM=m.MaDM
            SET c.ChuaGui=(o.TrangThai='Dang mo'),
                c.NoiNhan=IF(o.TrangThai='Dang mo', NULL, d.NoiCheBien)");
    }

    public function down(): void
    {
        Schema::table('PHIEU_XUAT_KHO', fn (Blueprint $t) => $t->dropColumn('MaCTOrder'));
        Schema::table('CHI_TIET_ORDER', fn (Blueprint $t) => $t->dropColumn(['ChuaGui','NoiNhan']));
        Schema::table('PHIEU_ORDER', fn (Blueprint $t) => $t->dropColumn(['MaCSLap','MaDatBan']));
    }
};
