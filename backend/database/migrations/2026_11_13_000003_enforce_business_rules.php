<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('PHIEU_NHAP_KHO', function (Blueprint $t) {
            $t->string('LyDoKhongPO')->nullable();
            $t->unsignedBigInteger('MaNVXacNhan')->nullable();
            $t->foreign('MaNVXacNhan')->references('MaNV')->on('NHAN_VIEN');
        });
        Schema::table('PHIEU_XUAT_KHO', fn (Blueprint $t) => $t->json('DeNghi')->nullable());
        Schema::table('THANH_TOAN', fn (Blueprint $t) => $t->unique('MaGiaoDichCong'));
        // A paid invoice may be linked to its closing report exactly once.
        DB::unprepared("CREATE TRIGGER protect_paid BEFORE UPDATE ON HOA_DON FOR EACH ROW
            BEGIN
              IF OLD.TrangThai='Da thanh toan' AND NOT (
                OLD.MaBC IS NULL AND NEW.MaBC IS NOT NULL AND NEW.MaHD=OLD.MaHD
                AND NEW.MaNV=OLD.MaNV AND (NEW.MaCa <=> OLD.MaCa)
                AND (NEW.MaNVDuyet <=> OLD.MaNVDuyet) AND NEW.NgayLap=OLD.NgayLap
                AND NEW.TongTien=OLD.TongTien AND NEW.GiamGia=OLD.GiamGia
                AND NEW.TrangThai=OLD.TrangThai
              ) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Hoa don da chot'; END IF;
            END");
        foreach (['DELETE'=>'OLD', 'INSERT'=>'NEW', 'UPDATE'=>'OLD'] as $event=>$row) {
            $condition = "MaHD={$row}.MaHD";
            if ($event === 'UPDATE') $condition .= ' OR MaHD=NEW.MaHD';
            DB::unprepared("CREATE TRIGGER protect_lines_{$event} BEFORE {$event} ON CT_HOA_DON FOR EACH ROW
                BEGIN IF EXISTS (SELECT 1 FROM HOA_DON WHERE ($condition) AND TrangThai='Da thanh toan')
                THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Hoa don da chot'; END IF; END");
        }
        DB::unprepared("CREATE TRIGGER protect_paid_delete BEFORE DELETE ON HOA_DON FOR EACH ROW
            BEGIN IF OLD.TrangThai='Da thanh toan' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Hoa don da chot'; END IF; END");
    }

    public function down(): void
    {
        foreach (['protect_paid','protect_paid_delete','protect_lines_DELETE','protect_lines_UPDATE','protect_lines_INSERT'] as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS $trigger");
        }
        Schema::table('THANH_TOAN', fn (Blueprint $t) => $t->dropUnique(['MaGiaoDichCong']));
        Schema::table('PHIEU_XUAT_KHO', fn (Blueprint $t) => $t->dropColumn('DeNghi'));
        Schema::table('PHIEU_NHAP_KHO', function (Blueprint $t) {
            $t->dropForeign(['MaNVXacNhan']);
            $t->dropColumn(['MaNVXacNhan','LyDoKhongPO']);
        });
    }
};
