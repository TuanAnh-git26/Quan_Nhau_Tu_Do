<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DiningState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DiningController extends Controller
{
    private const ACTIVE_ORDER_LOOKAHEAD_HOURS = 3;

    public function areas(Request $request)
    {
        $data = $request->validate([
            'MaCS' => ['nullable', 'integer', 'exists:CO_SO,MaCS'],
            'TrangThai' => ['nullable', Rule::in(['Dang hoat dong', 'Ngung hoat dong'])],
        ]);

        $query = DB::table('KHU_VUC as kv')
            ->join('CO_SO as cs', 'cs.MaCS', '=', 'kv.MaCS')
            ->leftJoin('BAN as b', 'b.MaKV', '=', 'kv.MaKV')
            ->select(
                'kv.MaKV', 'kv.TenKV', 'kv.MaCS', 'kv.TrangThai',
                'cs.TenCS', DB::raw('COUNT(b.MaBan) as SoLuongBan')
            )
            ->groupBy('kv.MaKV', 'kv.TenKV', 'kv.MaCS', 'kv.TrangThai', 'cs.TenCS')
            ->orderBy('kv.MaKV');

        if (!empty($data['MaCS'])) $query->where('kv.MaCS', $data['MaCS']);
        if (!empty($data['TrangThai'])) $query->where('kv.TrangThai', $data['TrangThai']);

        return response()->json($query->get());
    }

    public function storeArea(Request $request)
    {
        $data = $request->validate([
            'TenKV' => ['required', 'string', 'max:120'],
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
            'TrangThai' => ['nullable', Rule::in(['Dang hoat dong', 'Ngung hoat dong'])],
        ]);

        $exists = DB::table('KHU_VUC')
            ->where('MaCS', $data['MaCS'])
            ->whereRaw('LOWER(TenKV) = ?', [mb_strtolower(trim($data['TenKV']))])
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['TenKV' => 'Tên khu vực đã tồn tại tại cơ sở này.']);
        }

        $id = DB::table('KHU_VUC')->insertGetId([
            'TenKV' => trim($data['TenKV']),
            'MaCS' => $data['MaCS'],
            'TrangThai' => $data['TrangThai'] ?? 'Dang hoat dong',
        ], 'MaKV');

        return response()->json(['message' => 'Đã tạo khu vực.', 'MaKV' => $id], 201);
    }

    public function updateArea(Request $request, int $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $area = DB::table('KHU_VUC')->where('MaKV', $id)->lockForUpdate()->first();
            abort_unless($area, 404, 'Không tìm thấy khu vực.');

            $data = $request->validate([
                'TenKV' => ['required', 'string', 'max:120'],
                'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
                'TrangThai' => ['required', Rule::in(['Dang hoat dong', 'Ngung hoat dong'])],
            ]);

            $ids = DB::table('BAN')->where('MaKV', $id)->lockForUpdate()->pluck('MaBan');
            if ($ids->isNotEmpty() && (int) $area->MaCS !== (int) $data['MaCS']) {
                throw ValidationException::withMessages(['MaCS' => 'Không thể chuyển khu vực đã có bàn sang cơ sở khác.']);
            }
            if ($data['TrangThai'] === 'Ngung hoat dong') DiningState::requireFree($ids);
            $exists = DB::table('KHU_VUC')
                ->where('MaCS', $data['MaCS'])
                ->where('MaKV', '<>', $id)
                ->whereRaw('LOWER(TenKV) = ?', [mb_strtolower(trim($data['TenKV']))])
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages(['TenKV' => 'Tên khu vực đã tồn tại tại cơ sở này.']);
            }

            DB::table('PHIEU_KHIEU_NAI')->whereIn('MaBan',$ids)->whereNull('KhuVucLucNhan')
                ->update(['KhuVucLucNhan'=>$area->TenKV]);
            DB::table('KHU_VUC')->where('MaKV', $id)->update([
                'TenKV' => trim($data['TenKV']),
                'MaCS' => $data['MaCS'],
                'TrangThai' => $data['TrangThai'],
            ]);

            return response()->json(['message' => 'Đã cập nhật khu vực.']);
        }, 3);
    }

    public function destroyArea(int $id)
    {
        return DB::transaction(function () use ($id) {
            $area = DB::table('KHU_VUC')->where('MaKV', $id)->lockForUpdate()->first();
            abort_unless($area, 404, 'Không tìm thấy khu vực.');

            $ids = DB::table('BAN')->where('MaKV', $id)->lockForUpdate()->pluck('MaBan');
            DiningState::requireFree($ids);
            if ($ids->isNotEmpty()) {
                DB::table('KHU_VUC')->where('MaKV', $id)->update(['TrangThai' => 'Ngung hoat dong']);
                return response()->json(['message' => 'Khu vực đã có bàn nên được chuyển sang ngừng hoạt động, không xóa dữ liệu.']);
            }

            DB::table('KHU_VUC')->where('MaKV', $id)->delete();
            return response()->json(['message' => 'Đã xóa khu vực.']);
        }, 3);
    }

    public function tables(Request $request)
    {
        $data = $request->validate([
            'MaCS' => ['nullable', 'integer', 'exists:CO_SO,MaCS'],
            'MaKV' => ['nullable', 'integer', 'exists:KHU_VUC,MaKV'],
            'TrangThai' => ['nullable', Rule::in(['Trong', 'Dang giu cho', 'Dang phuc vu', 'Ngung su dung'])],
            'search' => ['nullable', 'string', 'max:60'],
        ]);

        $query = DB::table('BAN as b')
            ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
            ->join('CO_SO as cs', 'cs.MaCS', '=', 'kv.MaCS')
            ->select('b.MaBan', 'b.SoBan', 'b.SoCho', 'b.TrangThai', 'b.MaKV', 'kv.TenKV', 'kv.MaCS', 'cs.TenCS', 'kv.TrangThai as TrangThaiKV')
            ->orderBy('b.MaBan');

        if (!empty($data['MaCS'])) $query->where('kv.MaCS', $data['MaCS']);
        if (!empty($data['MaKV'])) $query->where('b.MaKV', $data['MaKV']);

        if (!empty($data['search'])) $query->where('b.SoBan', 'like', '%' . trim($data['search']) . '%');

        $tables = $query->get();
        $ids = $tables->pluck('MaBan');
        $bookings = DiningState::current($ids)->get(['l.MaBan','d.MaDatBan','d.TrangThai'])->groupBy('MaBan');
        $open = DiningState::openOrders($ids)->pluck('MaOrder', 'MaBan');
        foreach ($tables as $t) {
            $booking = $bookings->get($t->MaBan)?->first();
            $t->MaDatBan = $booking?->MaDatBan;
            $t->MaOrder = $open->get($t->MaBan);
            if ($t->MaOrder || $booking?->TrangThai === 'Khach da den') $t->TrangThai = 'Dang phuc vu';
            elseif ($t->TrangThaiKV !== 'Dang hoat dong') $t->TrangThai = 'Ngung su dung';
            elseif ($booking && $t->TrangThai === 'Trong') $t->TrangThai = 'Dang giu cho';
        }
        if (!empty($data['TrangThai'])) $tables = $tables->where('TrangThai', $data['TrangThai'])->values();
        return response()->json($tables);
    }

    public function storeTable(Request $request)
    {
        return DB::transaction(function () use ($request) {
            $data = $request->validate([
                'SoBan' => ['required', 'string', 'max:30'],
                'SoCho' => ['required', 'integer', 'min:1', 'max:1000'],
                'MaKV' => ['required', 'integer', 'exists:KHU_VUC,MaKV'],
                'TrangThai' => ['nullable', Rule::in(['Trong','Ngung su dung'])],
            ]);

            $area = DB::table('KHU_VUC')->where('MaKV', $data['MaKV'])->lockForUpdate()->first();
            if (!$area || $area->TrangThai !== 'Dang hoat dong' ||
                ($request->user()->TenVaiTro !== 'Quan tri he thong' && (int) $area->MaCS !== (int) $request->user()->MaCS)) {
                throw ValidationException::withMessages(['MaKV' => 'Khu vực không hoạt động.']);
            }

            $exists = DB::table('BAN')->where('MaKV', $data['MaKV'])->where('SoBan', trim($data['SoBan']))->exists();
            if ($exists) throw ValidationException::withMessages(['SoBan' => 'Số bàn đã tồn tại trong khu vực này.']);

            $id = DB::table('BAN')->insertGetId([
                'SoBan' => trim($data['SoBan']),
                'SoCho' => $data['SoCho'],
                'MaKV' => $data['MaKV'],
                'TrangThai' => $data['TrangThai'] ?? 'Trong',
            ], 'MaBan');

            return response()->json(['message' => 'Đã tạo bàn.', 'MaBan' => $id], 201);
        }, 3);
    }

    public function updateTable(Request $request, int $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $table = DB::table('BAN')->where('MaBan', $id)->lockForUpdate()->first();
            abort_unless($table, 404, 'Không tìm thấy bàn.');

            $data = $request->validate([
                'SoBan' => ['required', 'string', 'max:30'],
                'SoCho' => ['required', 'integer', 'min:1', 'max:1000'],
                'MaKV' => ['required', 'integer', 'exists:KHU_VUC,MaKV'],
                'TrangThai' => ['required', Rule::in(['Trong', 'Dang giu cho', 'Dang phuc vu', 'Ngung su dung'])],
            ]);

            $area = DB::table('KHU_VUC')->where('MaKV', $data['MaKV'])->lockForUpdate()->first();
            $branch = DB::table('KHU_VUC')->where('MaKV', $table->MaKV)->value('MaCS');
            if (!$area || $area->TrangThai !== 'Dang hoat dong' || (int) $area->MaCS !== (int) $branch) {
                throw ValidationException::withMessages(['MaKV' => 'Chọn khu vực đang hoạt động của cùng cơ sở.']);
            }
            if ($data['TrangThai'] !== $table->TrangThai || (int) $data['MaKV'] !== (int) $table->MaKV || $data['SoCho'] < $table->SoCho) {
                DiningState::requireFree([$id]);
            }
            if ($data['TrangThai'] !== $table->TrangThai && !in_array($data['TrangThai'], ['Trong','Ngung su dung'])) {
                throw ValidationException::withMessages(['TrangThai' => 'Trạng thái giữ chỗ và phục vụ được cập nhật từ đặt bàn và POS.']);
            }
            $exists = DB::table('BAN')->where('MaKV', $data['MaKV'])->where('SoBan', trim($data['SoBan']))->where('MaBan', '<>', $id)->exists();
            if ($exists) throw ValidationException::withMessages(['SoBan' => 'Số bàn đã tồn tại trong khu vực này.']);

            // Preserve the last known location for legacy complaints before a rename.
            $oldArea = DB::table('KHU_VUC')->where('MaKV',$table->MaKV)->value('TenKV');
            DB::table('PHIEU_KHIEU_NAI')->where('MaBan',$id)->whereNull('SoBanLucNhan')
                ->update(['SoBanLucNhan'=>$table->SoBan, 'KhuVucLucNhan'=>$oldArea]);
            DB::table('BAN')->where('MaBan', $id)->update([
                'SoBan' => trim($data['SoBan']),
                'SoCho' => $data['SoCho'],
                'MaKV' => $data['MaKV'],
                'TrangThai' => $data['TrangThai'],
            ]);

            return response()->json(['message' => 'Đã cập nhật bàn.']);
        }, 3);
    }

    public function destroyTable(int $id)
    {
        return DB::transaction(function () use ($id) {
            $table = DB::table('BAN')->where('MaBan', $id)->lockForUpdate()->first();
            abort_unless($table, 404, 'Không tìm thấy bàn.');

            DiningState::requireFree([$id]);
            DB::table('BAN')->where('MaBan', $id)->update(['TrangThai' => 'Ngung su dung']);
            return response()->json(['message' => 'Đã chuyển bàn sang trạng thái ngừng sử dụng.']);
        }, 3);
    }

    public function availableTables(Request $request)
    {
        $data = $request->validate([
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
            'ThoiGianDen' => ['required', 'date'],
            'ThoiGianKetThucDuKien' => ['required', 'date', 'after:ThoiGianDen','after:now'],
            'SoNguoi' => ['required', 'integer', 'min:1'],
            'MaDatBan' => ['nullable', 'integer', 'exists:DAT_BAN,MaDatBan'],
        ]);

        $query = DB::table('BAN as b')
            ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
            ->where('kv.MaCS', $data['MaCS'])
            ->where('kv.TrangThai', 'Dang hoat dong')
            ->where('b.TrangThai', '<>', 'Ngung su dung')
            ->orderByRaw('CASE WHEN b.SoCho >= ? THEN 0 ELSE 1 END', [$data['SoNguoi']])
            ->whereNotExists(function ($sub) use ($data) {
                $sub->selectRaw('1')
                    ->from('DAT_BAN_BAN as dbb')
                    ->join('DAT_BAN as db', 'db.MaDatBan', '=', 'dbb.MaDatBan')
                    ->whereColumn('dbb.MaBan', 'b.MaBan')
                    ->whereNotIn('db.TrangThai', ['Da huy', 'Hoan tat'])
                    ->where('db.ThoiGianDen', '<', $data['ThoiGianKetThucDuKien'])
                    ->where('db.ThoiGianKetThucDuKien', '>', $data['ThoiGianDen']);
                if (!empty($data['MaDatBan'])) $sub->where('db.MaDatBan', '<>', $data['MaDatBan']);
            })
            ->select('b.MaBan', 'b.SoBan', 'b.SoCho', 'b.TrangThai', 'b.MaKV', 'kv.TenKV', 'kv.MaCS')
            ->orderBy('b.SoCho')->orderBy('b.MaBan');

        // Order đang hoạt động chỉ ảnh hưởng khi khách đến trong thời gian gần; đặt bàn cho
        // ngày/giờ xa không bị chặn chỉ vì bàn đang có khách lúc này.
        if ($this->startsSoon($data['ThoiGianDen'])) {
            $query->whereNotExists(function ($sub) {
                $sub->selectRaw('1')->from('PHIEU_ORDER as po')
                    ->whereColumn('po.MaBan', 'b.MaBan')
                    ->whereIn('po.TrangThai', ['Dang mo', 'Da gui', 'Dang thanh toan']);
            });
        }

        return response()->json($query->get());
    }

    public function employees(Request $request)
    {
        $data = $request->validate(['MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS']]);
        return response()->json(DB::table('NHAN_VIEN')
            ->where('MaCS', $data['MaCS'])
            ->where('TrangThai', 'Dang lam')
            ->orderBy('MaNV')
            ->get(['MaNV', 'HoTen', 'SDT', 'MaCS']));
    }

    public function quickStoreEmployee(Request $request)
    {
        $data = $request->validate([
            'HoTen' => ['required', 'string', 'max:150'],
            'SDT' => ['nullable', 'string', 'max:20'],
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
        ]);

        $id = DB::table('NHAN_VIEN')->insertGetId([
            'HoTen' => trim($data['HoTen']),
            'SDT' => $data['SDT'] ?? null,
            'MaCS' => $data['MaCS'],
            'NgayVaoLam' => now()->toDateString(),
            'TrangThai' => 'Dang lam',
            'MaVT' => null,
        ], 'MaNV');

        return response()->json(DB::table('NHAN_VIEN')->where('MaNV', $id)->first(['MaNV', 'HoTen', 'SDT', 'MaCS']), 201);
    }

    public function customers(Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:150']]);
        $query = DB::table('KHACH_HANG')->select('MaKH', 'HoTen', 'SDT', 'GhiChu')->orderBy('MaKH');
        if (!empty($data['search'])) {
            $term = trim($data['search']);
            $query->where(function ($q) use ($term) {
                $q->where('HoTen', 'like', "%{$term}%")->orWhere('SDT', 'like', "%{$term}%");
            });
        }
        return response()->json($query->limit(50)->get());
    }

    private function reservationQuery()
    {
        return DB::table('DAT_BAN as db')
            ->leftJoin('KHACH_HANG as kh', 'kh.MaKH', '=', 'db.MaKH')
            ->leftJoin('NHAN_VIEN as nv', 'nv.MaNV', '=', 'db.MaNV')
            ->select(
                'db.MaDatBan', 'db.ThoiGianDen', 'db.ThoiGianKetThucDuKien',
                'db.SoNguoi', 'db.YeuCauDacBiet', 'db.TrangThai', 'db.GhiChu',
                'db.MaKH', 'db.MaNV', 'kh.HoTen', 'kh.SDT', 'nv.HoTen as NhanVienPhuTrach'
            );
    }

    private function attachReservationTables($rows)
    {
        foreach ($rows as $row) {
            $tables = DB::table('DAT_BAN_BAN as dbb')
                ->join('BAN as b', 'b.MaBan', '=', 'dbb.MaBan')
                ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
                ->where('dbb.MaDatBan', $row->MaDatBan)
                ->orderBy('b.MaBan')
                ->get(['b.MaBan', 'b.SoBan', 'b.MaKV', 'kv.TenKV']);
            $row->DanhSachMaBan = $tables->pluck('MaBan')->values();
            $row->DanhSachBan = $tables->pluck('SoBan')->values();
            $row->DanhSachBanText = $tables->pluck('SoBan')->implode(', ');
            $row->DanhSachKhuVuc = $tables->pluck('TenKV')->unique()->values();
            $row->DanhSachKhuVucText = $tables->pluck('TenKV')->unique()->implode(', ');
            $row->MaCS = DB::table('BAN as b')->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')->join('DAT_BAN_BAN as dbb', 'dbb.MaBan', '=', 'b.MaBan')->where('dbb.MaDatBan', $row->MaDatBan)->value('kv.MaCS');
        }
        return $rows;
    }

    public function reservations(Request $request)
    {
        $data = $request->validate([
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
            'TrangThai' => ['nullable', Rule::in(['Cho xac nhan', 'Da xac nhan', 'Khach da den', 'Da huy', 'Hoan tat'])],
            'search' => ['nullable', 'string', 'max:150'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = $this->reservationQuery()->whereExists(function ($sub) use ($data) {
            $sub->selectRaw('1')->from('DAT_BAN_BAN as dbb')
                ->join('BAN as b', 'b.MaBan', '=', 'dbb.MaBan')
                ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
                ->whereColumn('dbb.MaDatBan', 'db.MaDatBan')
                ->where('kv.MaCS', $data['MaCS']);
        });

        if (!empty($data['TrangThai'])) $query->where('db.TrangThai', $data['TrangThai']);
        if (!empty($data['from'])) $query->where('db.ThoiGianDen', '>=', $data['from']);
        if (!empty($data['to'])) $query->where('db.ThoiGianDen', '<=', $data['to']);
        if (!empty($data['search'])) {
            $term = trim($data['search']);
            $query->where(function ($q) use ($term) {
                $q->where('kh.HoTen', 'like', "%{$term}%")
                    ->orWhere('kh.SDT', 'like', "%{$term}%")
                    ->orWhere('db.MaDatBan', 'like', "%{$term}%");
            });
        }

        $rows = $query->orderByDesc('db.ThoiGianDen')->orderByDesc('db.MaDatBan')->limit(500)->get();
        return response()->json($this->attachReservationTables($rows));
    }

    private function validateReservation(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'HoTen' => ['required_without:MaKH', 'nullable', 'string', 'max:150'],
            'SDT' => ['required', 'string', 'max:20', 'regex:/^[+]?(?=(?:[ .-]*[0-9]){8,15}$)[0-9][0-9 .-]*$/'],
            'MaKH' => ['nullable', 'integer', 'exists:KHACH_HANG,MaKH'],
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
            'MaBan' => ['required', 'array', 'min:1'],
            'MaBan.*' => ['required', 'integer', 'distinct', 'exists:BAN,MaBan'],
            'MaNV' => ['nullable', 'integer', 'exists:NHAN_VIEN,MaNV'],
            'ThoiGianDen' => $id ? ['required','date'] : ['required','date','after_or_equal:now'],
            'ThoiGianKetThucDuKien' => ['required', 'date', 'after:ThoiGianDen','after:now'],
            'SoNguoi' => ['required', 'integer', 'min:1', 'max:1000'],
            'YeuCauDacBiet' => ['nullable', 'string', 'max:2000'],
            'GhiChu' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** Giờ đến nằm trong khoảng gần (mặc định 3 giờ tới) nên cần xét order đang hoạt động. */
    private function startsSoon(string $arrival): bool
    {
        $timestamp = strtotime($arrival);
        return $timestamp !== false && $timestamp <= time() + self::ACTIVE_ORDER_LOOKAHEAD_HOURS * 3600;
    }

    private function persistReservation(array $data, ?int $id = null): int
    {
        $tableIds = array_values(array_unique(array_map('intval', $data['MaBan'])));
        $tables = DB::table('BAN as b')->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
            ->whereIn('b.MaBan', $tableIds)->where('kv.MaCS', $data['MaCS'])
            ->where('kv.TrangThai', 'Dang hoat dong')->where('b.TrangThai', '<>', 'Ngung su dung')
            ->lockForUpdate()->get(['b.MaBan', 'b.SoCho']);

        if ($tables->count() !== count($tableIds)) {
            throw ValidationException::withMessages(['MaBan' => 'Một hoặc nhiều bàn không thuộc cơ sở đã chọn hoặc đã ngừng sử dụng.']);
        }
        if ($tables->sum('SoCho') < (int) $data['SoNguoi']) {
            throw ValidationException::withMessages(['SoNguoi' => 'Tổng sức chứa của các bàn đã chọn chưa đủ số khách.']);
        }

        $activeOrder = $this->startsSoon($data['ThoiGianDen']) && DB::table('PHIEU_ORDER')
            ->whereIn('MaBan', $tableIds)
            ->whereIn('TrangThai', ['Dang mo', 'Da gui', 'Dang thanh toan'])->exists();
        if ($activeOrder) {
            throw ValidationException::withMessages(['MaBan' => 'Một trong các bàn đang có order hoạt động.']);
        }

        $conflict = DB::table('DAT_BAN_BAN as dbb')->join('DAT_BAN as db', 'db.MaDatBan', '=', 'dbb.MaDatBan')
            ->whereIn('dbb.MaBan', $tableIds)->whereNotIn('db.TrangThai', ['Da huy', 'Hoan tat'])
            ->where('db.ThoiGianDen', '<', $data['ThoiGianKetThucDuKien'])
            ->where('db.ThoiGianKetThucDuKien', '>', $data['ThoiGianDen']);
        if ($id) $conflict->where('db.MaDatBan', '<>', $id);
        if ($conflict->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['MaBan' => 'Có bàn đã được đặt trong khoảng thời gian này. Vui lòng chọn bàn hoặc khung giờ khác.']);
        }

        if (!empty($data['MaNV']) && !DB::table('NHAN_VIEN')->where('MaNV', $data['MaNV'])
            ->where('MaCS', $data['MaCS'])->where('TrangThai','Dang lam')->exists()) {
            throw ValidationException::withMessages(['MaNV' => 'Nhân viên phải đang làm việc tại cơ sở đặt bàn.']);
        }
        $customerId = $data['MaKH'] ?? null;
        $phone = trim($data['SDT']);
        if ($customerId && !DB::table('KHACH_HANG')->where('MaKH', $customerId)->where('SDT', $phone)->exists()) {
            throw ValidationException::withMessages(['SDT' => 'Số điện thoại không khớp với khách hàng đã chọn.']);
        }
        if (!$customerId) {
            $customerId = DB::table('KHACH_HANG')->where('SDT', $phone)
                ->where('HoTen', trim($data['HoTen']))->value('MaKH');
            if (!$customerId) {
                $customerId = DB::table('KHACH_HANG')->insertGetId([
                    'HoTen' => trim($data['HoTen'] ?? 'Khách hàng'),
                    'SDT' => $data['SDT'] ?? null,
                    'GhiChu' => null,
                ], 'MaKH');
            }
        }

        $payload = [
            'ThoiGianDen' => date('Y-m-d H:i:s', strtotime($data['ThoiGianDen'])),
            'ThoiGianKetThucDuKien' => date('Y-m-d H:i:s', strtotime($data['ThoiGianKetThucDuKien'])),
            'SoNguoi' => $data['SoNguoi'],
            'YeuCauDacBiet' => $data['YeuCauDacBiet'] ?? null,
            'GhiChu' => $data['GhiChu'] ?? null,
            'MaKH' => $customerId,
            'MaNV' => $data['MaNV'] ?? null,
        ];

        if ($id) {
            DB::table('DAT_BAN')->where('MaDatBan', $id)->update($payload);
            DB::table('DAT_BAN_BAN')->where('MaDatBan', $id)->delete();
            $reservationId = $id;
        } else {
            $payload['TrangThai'] = 'Cho xac nhan';
            $reservationId = DB::table('DAT_BAN')->insertGetId($payload, 'MaDatBan');
        }

        foreach ($tableIds as $tableId) {
            DB::table('DAT_BAN_BAN')->insert(['MaDatBan' => $reservationId, 'MaBan' => $tableId]);
        }

        return $reservationId;
    }

    public function storeReservation(Request $request)
    {
        $data = $this->validateReservation($request);
        $id = DB::transaction(function () use ($data) {
            $id = $this->persistReservation($data);
            $this->writeLog('Tao dat ban',
                "Phiếu #{$id}, bàn: " . implode(',', $data['MaBan']) .
                "; đến {$data['ThoiGianDen']}; kết thúc dự kiến {$data['ThoiGianKetThucDuKien']}; " .
                "trạng thái Cho xac nhan.");
            return $id;
        });
        return response()->json(['message' => 'Đã tạo phiếu đặt bàn.', 'MaDatBan' => $id], 201);
    }

    public function updateReservation(Request $request, int $id)
    {
        $data = $this->validateReservation($request, $id);
        DB::transaction(function () use ($id, $data) {
            $reservation = DB::table('DAT_BAN')->where('MaDatBan', $id)->lockForUpdate()->first();
            abort_unless($reservation, 404, 'Không tìm thấy phiếu đặt bàn.');
            if (!in_array($reservation->TrangThai, ['Cho xac nhan','Da xac nhan'], true)) {
                throw ValidationException::withMessages([
                    'TrangThai' => 'Phiếu đã kết thúc, không thể chỉnh sửa.',
                ]);
            }

            $oldTables = DB::table('DAT_BAN_BAN')->where('MaDatBan', $id)
                ->orderBy('MaBan')->pluck('MaBan')->implode(',');
            $this->persistReservation($data, $id);
            $this->writeLog('Sua dat ban',
                "Phiếu #{$id}, bàn {$oldTables} -> " . implode(',', $data['MaBan']) .
                "; giờ đến {$reservation->ThoiGianDen} -> {$data['ThoiGianDen']}; " .
                "trạng thái {$reservation->TrangThai}.");
        });
        return response()->json(['message' => 'Đã cập nhật phiếu đặt bàn.']);
    }

    public function updateReservationStatus(Request $request, int $id)
    {
        $data = $request->validate([
            'TrangThai' => ['required', Rule::in([
                'Cho xac nhan', 'Da xac nhan', 'Khach da den', 'Da huy', 'Hoan tat',
            ])],
        ]);

        DiningState::changeBooking($id, $data['TrangThai']);
        return response()->json(['message' => 'Đã cập nhật trạng thái phiếu đặt bàn.']);
    }

    public function cancelReservation(int $id)
    {
        DiningState::changeBooking($id, 'Da huy');
        return response()->json(['message' => 'Đã hủy phiếu đặt bàn.']);
    }

    private function writeLog(string $action, string $details): void
    {
        DB::table('NHAT_KY')->insert([
            'ThoiGian' => now(),
            'HanhDong' => $action,
            'DoiTuong' => 'DAT_BAN',
            'NoiDungThayDoi' => $details,
            'MaTK' => request()->user()?->getAuthIdentifier(),
        ]);
    }
}
