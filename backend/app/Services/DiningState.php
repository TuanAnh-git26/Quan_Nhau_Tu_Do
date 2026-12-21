<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DiningState
{
    // Imported or seeded tickets may predate the snapshot taken at dispatch.
    public static function preserveDepartment(string $key, int $id): void
    {
        DB::table('CHI_TIET_ORDER as c')
            ->join('MON as m', 'm.MaMon', '=', 'c.MaMon')
            ->join('DANH_MUC_MON as d', 'd.MaDM', '=', 'm.MaDM')
            ->where($key, $id)->whereNull('c.NoiNhan')->where('c.ChuaGui', false)
            ->update(['c.NoiNhan' => DB::raw('d.NoiCheBien')]);
    }

    public static function openOrders($tables)
    {
        return DB::table('PHIEU_ORDER')->whereIn('MaBan', $tables)
            ->whereIn('TrangThai', ['Dang mo','Da gui','Dang thanh toan']);
    }

    public static function bookings($tables)
    {
        return DB::table('DAT_BAN_BAN as l')->join('DAT_BAN as d', 'l.MaDatBan', '=', 'd.MaDatBan')
            ->whereIn('l.MaBan', $tables)->whereNotIn('d.TrangThai', ['Da huy','Hoan tat']);
    }

    public static function current($tables)
    {
        $now = now();
        return self::bookings($tables)->where(function ($q) use ($now) {
            $q->where('d.TrangThai', 'Khach da den')->orWhere(function ($q) use ($now) {
                $q->where('d.ThoiGianDen', '<=', $now)->where('d.ThoiGianKetThucDuKien', '>', $now);
            });
        })->orderByRaw("CASE WHEN d.TrangThai = 'Khach da den' THEN 0 ELSE 1 END");
    }

    public static function requireFree($tables): void
    {
        if (self::openOrders($tables)->lockForUpdate()->first() ||
            self::bookings($tables)->where(function ($q) {
                $q->where('d.TrangThai', 'Khach da den')->orWhere('d.ThoiGianKetThucDuKien', '>', now());
            })->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['MaBan' => 'Bàn còn order hoặc lịch đặt. Vui lòng xử lý trước khi thay đổi.']);
        }
    }

    public static function changeBooking(int $id, string $next): void
    {
        DB::transaction(function () use ($id, $next) {
            $booking = DB::table('DAT_BAN')->where('MaDatBan', $id)->lockForUpdate()->first();
            abort_unless($booking, 404);
            if ($next === 'Da xac nhan' && now()->gte($booking->ThoiGianKetThucDuKien)) {
                throw ValidationException::withMessages(['ThoiGianDen' => 'Phiếu đã quá giờ. Hãy đổi lịch hoặc hủy phiếu.']);
            }
            $allowed = [
                'Cho xac nhan' => ['Da xac nhan','Da huy'],
                'Da xac nhan' => ['Khach da den','Da huy'],
                'Khach da den' => ['Hoan tat'],
            ];
            if (!in_array($next, $allowed[$booking->TrangThai] ?? [], true)) {
                throw ValidationException::withMessages(['TrangThai' => 'Phiếu đã thay đổi hoặc không thể chuyển sang trạng thái này.']);
            }
            $ids = DB::table('DAT_BAN_BAN')->where('MaDatBan', $id)->pluck('MaBan');
            $tables = DB::table('BAN as b')->join('KHU_VUC as k', 'k.MaKV', '=', 'b.MaKV')
                ->whereIn('b.MaBan', $ids)->orderBy('b.MaBan')->lockForUpdate()
                ->get(['b.*','k.TrangThai as KhuVuc']);
            if ($next === 'Khach da den') {
                if (now()->lt($booking->ThoiGianDen) || now()->gte($booking->ThoiGianKetThucDuKien)) {
                    throw ValidationException::withMessages(['ThoiGianDen' => 'Ngoài khung giờ đặt. Hãy điều chỉnh lịch trước khi nhận khách.']);
                }
                if ($tables->sum('SoCho') < $booking->SoNguoi ||
                    $tables->contains(fn ($t) => $t->KhuVuc !== 'Dang hoat dong' || in_array($t->TrangThai, ['Ngung su dung','Dang phuc vu'])) ||
                    self::current($ids)->where('d.MaDatBan', '<>', $id)->lockForUpdate()->first() ||
                    self::openOrders($ids)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['MaBan' => 'Bàn không còn sẵn sàng. Hãy kiểm tra lại sơ đồ bàn.']);
                }
                DB::table('BAN')->whereIn('MaBan', $ids)->update(['TrangThai' => 'Dang phuc vu']);
            }
            if ($next === 'Hoan tat') {
                if (self::openOrders($ids)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['MaBan' => 'Cần kết thúc các order trước khi trả bàn.']);
                }
                DB::table('BAN')->whereIn('MaBan', $ids)->where('TrangThai','Dang phuc vu')->update(['TrangThai' => 'Trong']);
            }
            DB::table('DAT_BAN')->where('MaDatBan', $id)->update(['TrangThai' => $next]);
            DB::table('NHAT_KY')->insert([
                'MaTK' => request()->user()?->MaTK, 'ThoiGian' => now(), 'DoiTuong' => 'DAT_BAN',
                'HanhDong' => $next === 'Da huy' ? 'Huy dat ban' : 'Doi trang thai dat ban',
                'NoiDungThayDoi' => "Phiếu #$id, bàn {$ids->implode(',')}, giờ $booking->ThoiGianDen: $booking->TrangThai → $next",
            ]);
        }, 3);
    }
}
