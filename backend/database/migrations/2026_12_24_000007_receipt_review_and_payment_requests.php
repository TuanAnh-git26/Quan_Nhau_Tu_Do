<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('PHIEU_ORDER', function (Blueprint $table) {
            $table->dateTime('YeuCauThanhToanLuc')->nullable();
            $table->unsignedBigInteger('NguoiYeuCau')->nullable();
        });
        Schema::table('DON_DAT_HANG', function (Blueprint $table) {
            $table->dateTime('GuiLuc')->nullable();
            $table->string('EmailNhan')->nullable();
            $table->dateTime('QuyetDinhLuc')->nullable();
            $table->date('NgayGiaoTiep')->nullable();
        });
        Schema::table('PHIEU_NHAP_KHO', fn (Blueprint $t) => $t->json('HangLoai')->nullable());
        Schema::table('CT_PHIEU_NHAP', function (Blueprint $table) {
            $table->string('XuLyVuot', 20)->nullable();
            $table->unsignedBigInteger('NguoiXuLy')->nullable();
            $table->dateTime('XuLyLuc')->nullable();
            $table->string('LyDoXuLy')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('CT_PHIEU_NHAP', fn (Blueprint $t) => $t->dropColumn(['XuLyVuot','NguoiXuLy','XuLyLuc','LyDoXuLy']));
        Schema::table('PHIEU_NHAP_KHO', fn (Blueprint $t) => $t->dropColumn('HangLoai'));
        Schema::table('DON_DAT_HANG', fn (Blueprint $t) => $t->dropColumn(['GuiLuc','EmailNhan','QuyetDinhLuc','NgayGiaoTiep']));
        Schema::table('PHIEU_ORDER', fn (Blueprint $t) => $t->dropColumn(['YeuCauThanhToanLuc','NguoiYeuCau']));
    }
};
