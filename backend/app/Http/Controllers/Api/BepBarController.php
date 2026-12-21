<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BepBarController extends Controller
{
    private const NEXT = [
        'Cho che bien' => 'Da nhan',
        'Da nhan' => 'Dang che bien',
        'Dang che bien' => 'Hoan tat',
    ];

    private function itemsQuery(int $branchId)
    {
        return DB::table('CHI_TIET_ORDER as ct')
            ->join('PHIEU_ORDER as po', 'po.MaOrder', '=', 'ct.MaOrder')
            ->join('BAN as b', 'b.MaBan', '=', 'po.MaBan')
            ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
            ->join('MON as m', 'm.MaMon', '=', 'ct.MaMon')
            ->join('DANH_MUC_MON as dm', 'dm.MaDM', '=', 'm.MaDM')
            ->join('NHAN_VIEN as nv', 'nv.MaNV', '=', 'po.MaNV')
            ->leftJoin('PHIEU_XUAT_KHO as px', fn ($join) => $join
                ->on('px.MaCTOrder', '=', 'ct.MaCTOrder')->where('px.TrangThai', 'Cho xac nhan'))
            ->where('ct.ChuaGui', false)
            ->where('kv.MaCS', $branchId)
            ->whereIn('po.TrangThai', ['Da gui', 'Dang thanh toan'])
            ->where('ct.TrangThaiMon', '<>', 'Da huy')
            ->select([
                'ct.MaCTOrder', 'ct.MaOrder', 'ct.MaMon', 'ct.SoLuong',
                'ct.GhiChu', 'ct.TrangThaiMon', 'ct.ThoiGianNhan',
                'ct.ThoiGianBatDauCheBien', 'ct.ThoiGianHoanTat',
                'po.ThoiGianTao', 'po.MaNV', 'b.SoBan', 'kv.TenKV', 'kv.MaCS',
                'm.TenMon', 'm.DonViTinh', 'dm.TenDM', DB::raw('COALESCE(ct.NoiNhan, dm.NoiCheBien) as NoiCheBien'),
                'nv.HoTen as NhanVienPhuTrach', 'px.MaPX as ChoNguyenLieu', 'px.NgayXuat',
            ]);
    }

    public function index(Request $request)
    {
        $data = $request->validate([
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
            'BoPhan' => ['nullable', Rule::in(['Bep', 'Bar'])],
            'NoiCheBien' => ['nullable', Rule::in(['Bep', 'Bar'])],
            'TrangThaiMon' => ['nullable', Rule::in([
                'Cho che bien', 'Da nhan', 'Dang che bien', 'Hoan tat', 'Tat ca',
            ])],
            'q' => ['nullable', 'string', 'max:100'],
            'board' => ['sometimes', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $query = $this->itemsQuery((int) $data['MaCS']);

        $department = $data['BoPhan'] ?? $data['NoiCheBien'] ?? null;
        if (in_array($request->user()->TenVaiTro, ['Bep','Bar'], true)) {
            $department = $request->user()->TenVaiTro;
        }
        $departments = [];
        if ($request->boolean('board')) {
            $departments = (clone $query)->select(DB::raw('COALESCE(ct.NoiNhan, dm.NoiCheBien) as dept'))
                ->selectRaw('COUNT(*) as quantity')->where('ct.TrangThaiMon', '<>', 'Hoan tat')
                ->when(in_array($request->user()->TenVaiTro, ['Bep','Bar'], true),
                    fn ($q) => $q->whereRaw('COALESCE(ct.NoiNhan, dm.NoiCheBien) = ?', [$department]))
                ->groupBy('dept')->pluck('quantity', 'dept');
        }
        if ($department) {
            $query->whereRaw('COALESCE(ct.NoiNhan, dm.NoiCheBien) = ?', [$department]);
        }

        $status = $data['TrangThaiMon'] ?? null;

        if ($status && $status !== 'Tat ca') {
            $query->where('ct.TrangThaiMon', $status);
        } elseif (!$status) {
            $query->where(function ($q) {
                $q->whereIn('ct.TrangThaiMon', [
                    'Cho che bien', 'Da nhan', 'Dang che bien',
                ])->orWhere(function ($done) {
                    $done->where('ct.TrangThaiMon', 'Hoan tat')
                        ->whereDate('ct.ThoiGianHoanTat', now()->toDateString());
                });
            });
        }

        if (($data['q'] ?? '') !== '') {
            $word = trim($data['q']);

            $query->where(function ($q) use ($word) {
                $q->where('m.TenMon', 'like', "%{$word}%")
                    ->orWhere('b.SoBan', 'like', "%{$word}%")
                    ->orWhere('nv.HoTen', 'like', "%{$word}%")
                    ->orWhere('kv.TenKV', 'like', "%{$word}%");

                if (ctype_digit($word)) {
                    $q->orWhere('ct.MaCTOrder', (int) $word)
                        ->orWhere('po.MaOrder', (int) $word);
                }
            });
        }

        // The counters cover all matching tickets, including other pages.
        $byStatus = $request->boolean('board') ? null : (clone $query)->select('ct.TrangThaiMon')
            ->selectRaw('COUNT(*) AS quantity')->groupBy('ct.TrangThaiMon')
            ->pluck('quantity', 'ct.TrangThaiMon');

        $query->orderByRaw(
            "CASE ct.TrangThaiMon
                WHEN 'Cho che bien' THEN 0
                WHEN 'Da nhan' THEN 1
                WHEN 'Dang che bien' THEN 2
                ELSE 3
            END"
        )
        ->orderBy('ct.ThoiGianNhan')
        ->orderBy('ct.MaCTOrder');

        // A board has independent scroll columns. Derive all column counts from
        // the same result so a concurrent transition cannot desync the badges.
        $result = $request->boolean('board')
            ? ['data' => $query->get(), 'departments' => $departments]
            : $query->paginate((int) ($data['per_page'] ?? 10), ['*'], 'page', null, $byStatus->sum())->toArray();
        if ($request->boolean('board')) {
            $byStatus = $result['data']->countBy('TrangThaiMon');
        }
        return response()->json($result + ['counts' => [
            'pending' => ($byStatus['Cho che bien'] ?? 0) + ($byStatus['Da nhan'] ?? 0),
            'cooking' => (int) ($byStatus['Dang che bien'] ?? 0),
            'completed' => (int) ($byStatus['Hoan tat'] ?? 0),
        ]]);
    }

    public function updateStatus(Request $request, int $detailId)
    {
        $data = $request->validate([
            'MaCS' => ['nullable', 'integer', 'exists:CO_SO,MaCS'],
            'BoPhan' => ['nullable', Rule::in(['Bep', 'Bar'])],
            'TrangThaiHienTai' => [
                'nullable',
                Rule::in(array_keys(self::NEXT))
            ],
            'TrangThaiMon' => [
                'required',
                'in:Da nhan,Dang che bien,Hoan tat'
            ],
        ]);

        if (in_array($request->user()->TenVaiTro, ['Bep','Bar'], true)) {
            $data['BoPhan'] = $request->user()->TenVaiTro;
        }
        $result = DB::transaction(function () use ($detailId, $data) {
            $line = DB::table('CHI_TIET_ORDER')
                ->where('MaCTOrder', $detailId)
                ->lockForUpdate()
                ->first();

            abort_unless($line, 404, 'Không tìm thấy món trong order.');

            $info = DB::table('CHI_TIET_ORDER as ct')
                ->join('PHIEU_ORDER as po', 'po.MaOrder', '=', 'ct.MaOrder')
                ->join('BAN as b', 'b.MaBan', '=', 'po.MaBan')
                ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
                ->join('MON as m', 'm.MaMon', '=', 'ct.MaMon')
                ->join('DANH_MUC_MON as dm', 'dm.MaDM', '=', 'm.MaDM')
                ->where('ct.MaCTOrder', $detailId)
                ->first([
                    'kv.MaCS',
                    DB::raw('COALESCE(ct.NoiNhan, dm.NoiCheBien) as NoiCheBien'),
                    'po.TrangThai as TrangThaiOrder'
                ]);

            abort_unless(
                $info,
                404,
                'Không tìm thấy cơ sở hoặc bộ phận chế biến.'
            );

            if (
                isset($data['MaCS']) &&
                (int) $data['MaCS'] !== (int) $info->MaCS
            ) {
                abort(403, 'Món không thuộc cơ sở đã chọn.');
            }

            if (
                isset($data['BoPhan']) &&
                $data['BoPhan'] !== $info->NoiCheBien
            ) {
                abort(403, 'Món thuộc bộ phận khác.');
            }

            if (!in_array(
                $info->TrangThaiOrder,
                ['Da gui', 'Dang thanh toan'],
                true
            )) {
                throw ValidationException::withMessages([
                    'TrangThaiMon' => 'Order chưa được gửi hoặc đã kết thúc.',
                ]);
            }

            abort_if($line->ChuaGui, 422, 'Món chưa gửi.');
            abort_if(DB::table('PHIEU_XUAT_KHO')->where('MaCTOrder', $detailId)
                ->where('TrangThai', 'Cho xac nhan')->exists(), 422, 'Đang chờ Kho xác nhận xuất nguyên liệu.');

            if ($line->TrangThaiMon === 'Da huy') {
                throw ValidationException::withMessages([
                    'TrangThaiMon' => 'Món đã bị hủy, không thể cập nhật.',
                ]);
            }

            if (
                isset($data['TrangThaiHienTai']) &&
                $line->TrangThaiMon !== $data['TrangThaiHienTai']
            ) {
                abort(
                    409,
                    'Món vừa được thiết bị khác cập nhật. Hãy làm mới dữ liệu.'
                );
            }

            if (
                (self::NEXT[$line->TrangThaiMon] ?? null)
                !== $data['TrangThaiMon']
            ) {
                throw ValidationException::withMessages([
                    'TrangThaiMon' =>
                        'Không thể chuyển trạng thái món theo quy trình hiện tại.',
                ]);
            }

            $update = [
                'PhienBan' => $line->PhienBan + 1,
                'TrangThaiMon' => $data['TrangThaiMon']
            ];

            if ($data['TrangThaiMon'] === 'Da nhan') {
                $update['ThoiGianNhan'] =
                    $line->ThoiGianNhan ?: now();
            } elseif ($data['TrangThaiMon'] === 'Dang che bien') {
                $update['ThoiGianBatDauCheBien'] =
                    $line->ThoiGianBatDauCheBien ?: now();
            } else {
                $update['ThoiGianHoanTat'] =
                    $line->ThoiGianHoanTat ?: now();
            }

            DB::table('CHI_TIET_ORDER')
                ->where('MaCTOrder', $detailId)
                ->where('TrangThaiMon', $line->TrangThaiMon)
                ->update($update);

            DB::table('NHAT_KY')->insert([
                'ThoiGian' => now(),
                'HanhDong' => 'Cap nhat trang thai mon',
                'DoiTuong' => 'CHI_TIET_ORDER',
                'NoiDungThayDoi' => "Món #{$detailId}: {$line->TrangThaiMon} -> {$data['TrangThaiMon']}.",
                'MaTK' => request()->user()?->getAuthIdentifier(),
            ]);

            return DB::table('CHI_TIET_ORDER')
                ->where('MaCTOrder', $detailId)
                ->first();
        });

        return response()->json([
            'message' => 'Đã cập nhật trạng thái chế biến.',
            'data' => $result,
        ]);
    }

    public function notifications(Request $request)
    {
        $data = $request->validate([
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
        ]);

        $branch = (int) $data['MaCS'];
        $read = Cache::store('file')->get('bepbar_read_' . $branch . '_' . $request->user()->MaTK, []);

        $rows = $this->itemsQuery($branch)
            ->when($request->user()->TenVaiTro === 'Phuc vu',
                fn ($q) => $q->where('po.MaNV', $request->user()->MaNV))
            ->where(fn ($q) => $q->whereNotNull('px.MaPX')->orWhere(fn ($done) => $done
                ->where('ct.TrangThaiMon','Hoan tat')->where('ct.ThoiGianHoanTat', '>=', now()->subHours(24))))
            ->orderByDesc('px.MaPX')
            ->orderByDesc('ct.ThoiGianHoanTat')
            ->get();

        foreach ($rows as $row) {
            $row->MaTB = $row->ChoNguyenLieu ? -$row->ChoNguyenLieu : $row->MaCTOrder;
            $row->ThoiGianTao = $row->NgayXuat ?? $row->ThoiGianHoanTat;
            $row->NhanVienNhan = $row->NhanVienPhuTrach;

            $row->NoiDung =
                "Món {$row->TenMon} tại bàn {$row->SoBan}: " .
                (
                    $row->TrangThaiMon === 'Hoan tat'
                        ? 'đã hoàn tất.'
                        : 'thiếu nguyên liệu, đang chờ Kho xác nhận.'
                );

            $row->DaDoc = in_array(
                (int) $row->MaTB,
                (array) $read,
                true
            );
        }

        return response()->json($rows);
    }

    public function markNotificationRead(
        Request $request,
        int $notificationId
    ) {
        $data = $request->validate([
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
        ]);

        $branch = (int) $data['MaCS'];

        abort_unless(
            $this->itemsQuery($branch)
                ->where($notificationId < 0 ? 'px.MaPX' : 'ct.MaCTOrder', abs($notificationId))
                ->exists(),
            404,
            'Không tìm thấy thông báo ở cơ sở đang chọn.'
        );

        $key = 'bepbar_read_' . $branch . '_' . $request->user()->MaTK;
        $read = Cache::store('file')->get($key, []);
        $read[] = $notificationId;

        Cache::store('file')->put(
            $key,
            array_values(array_unique(array_map('intval', $read))),
            now()->addDays(30)
        );

        return response()->json([
            'message' => 'Đã đánh dấu thông báo là đã đọc.'
        ]);
    }
}
