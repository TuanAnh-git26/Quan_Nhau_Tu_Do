<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DiningState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    private const ACTIVE_ORDER_STATUSES = ['Dang mo', 'Da gui', 'Dang thanh toan'];

    // Danh sách người có chức danh duyệt hủy/sửa món tại cơ sở.
    public function supervisors(Request $request)
    {
        $data = $request->validate([
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
        ]);
        $rows = DB::table('NHAN_VIEN as nv')
            ->join('VI_TRI as vt', 'vt.MaVT', '=', 'nv.MaVT')
            ->where('nv.MaCS', $data['MaCS'])
            ->where('nv.TrangThai', 'Dang lam')
            ->orderBy('nv.HoTen')
            ->get(['nv.MaNV', 'nv.HoTen', 'vt.TenVT']);

        return response()->json($rows->filter(function ($row) {
            $title = Str::ascii(mb_strtolower($row->TenVT, 'UTF-8'));
            return str_contains($title, 'giam sat')
                || str_contains($title, 'quan ly')
                || str_contains($title, 'truong ca');
        })->values());
    }

    public function index(Request $request)
    {
        $data = $request->validate([
            'MaCS' => ['required', 'integer', 'exists:CO_SO,MaCS'],
            'includeClosed' => ['nullable', 'boolean'],
        ]);

        $query = DB::table('PHIEU_ORDER as po')
            ->join('BAN as b', 'b.MaBan', '=', 'po.MaBan')
            ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
            ->join('NHAN_VIEN as nv', 'nv.MaNV', '=', 'po.MaNV')
            ->leftJoin('CHI_TIET_ORDER as ct', 'ct.MaOrder', '=', 'po.MaOrder')
            ->where('kv.MaCS', $data['MaCS'])
            ->select(
                'po.MaOrder', 'po.MaBan', 'po.MaNV', 'po.ThoiGianTao', 'po.TrangThai',
                'b.SoBan', 'kv.TenKV', 'nv.HoTen as NhanVienPhuTrach',
                DB::raw("COALESCE(SUM(CASE WHEN ct.TrangThaiMon <> 'Da huy' THEN ct.SoLuong ELSE 0 END), 0) as TongSoLuong"),
                DB::raw("COALESCE(SUM(CASE WHEN ct.TrangThaiMon <> 'Da huy' THEN ct.SoLuong * ct.DonGia ELSE 0 END), 0) as TamTinh")
            )
            ->groupBy('po.MaOrder', 'po.MaBan', 'po.MaNV', 'po.ThoiGianTao', 'po.TrangThai', 'b.SoBan', 'kv.TenKV', 'nv.HoTen')
            ->orderByDesc('po.MaOrder');

        if (empty($data['includeClosed'])) {
            $query->whereIn('po.TrangThai', self::ACTIVE_ORDER_STATUSES);
        }

        return response()->json($query->limit(500)->get());
    }

    /** Commit a locally drafted order and all its lines together. Never attach it to a different party. */
    public function offline(Request $request)
    {
        $data = $request->validate([
            'MaBan'=>['required','integer','exists:BAN,MaBan'],
            'MaNV'=>['required','integer','exists:NHAN_VIEN,MaNV'],
            'MaYeuCau'=>['required','string','max:60'],
            'items'=>['required','array','min:1','max:100'],
            'items.*.MaMon'=>['required','integer'],
            'items.*.SoLuong'=>['required','integer','min:1','max:999'],
            'items.*.DonGia'=>['required','numeric','min:0'],
            'items.*.GhiChu'=>['nullable','string','max:1000'],
        ]);
        return DB::transaction(function () use ($request, $data) {
            $table = DB::table('BAN')->where('MaBan',$data['MaBan'])->lockForUpdate()->first();
            $prefix = 'draft:'.$data['MaYeuCau'].':';
            $prior = DB::table('CHI_TIET_ORDER as ct')->join('PHIEU_ORDER as po','po.MaOrder','=','ct.MaOrder')
                ->where('ct.MaYeuCau',$prefix.'0')->lockForUpdate()->first(['po.MaOrder','po.MaBan','po.MaNV']);
            if ($prior) {
                abort_unless((int)$prior->MaBan === (int)$data['MaBan'] && (int)$prior->MaNV === (int)$data['MaNV'],
                    409, 'Mã đồng bộ đã được sử dụng.');
                return response()->json(['MaOrder'=>$prior->MaOrder]);
            }
            abort_unless($table && $table->TrangThai === 'Trong', 409, 'Bàn đã thay đổi. Kiểm tra lại trước khi nhận khách.');
            $created = $this->store($request)->getData();
            abort_if($created->DaTonTai, 409, 'Đã có order khác trên bàn.');
            foreach (array_values($data['items']) as $index=>$line) {
                $line['MaYeuCau'] = $prefix.$index;
                $response = $this->addItem(Request::create('/', 'POST', $line), $created->MaOrder);
                $saved = DB::table('CHI_TIET_ORDER')->where('MaCTOrder',$response->getData()->MaCTOrder)->first();
                abort_unless((float)$saved->DonGia === (float)$line['DonGia'], 409, 'Giá món đã thay đổi. Hãy xác nhận lại.');
            }
            $this->send($created->MaOrder);
            return response()->json(['MaOrder'=>$created->MaOrder], 201);
        }, 3);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'MaBan' => ['required', 'integer', 'exists:BAN,MaBan'],
            'MaNV' => ['required', 'integer', 'exists:NHAN_VIEN,MaNV'],
        ]);

        $result = DB::transaction(function () use ($data) {
            $table = DB::table('BAN as b')
                ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
                ->where('b.MaBan', $data['MaBan'])
                ->lockForUpdate()
                ->first(['b.MaBan', 'b.TrangThai', 'kv.MaCS', 'kv.TrangThai as AreaStatus']);

            if (!$table || $table->TrangThai === 'Ngung su dung') {
                throw ValidationException::withMessages(['MaBan' => 'Bàn không tồn tại hoặc đã ngừng sử dụng.']);
            }

            $employee = DB::table('NHAN_VIEN')->where('MaNV', $data['MaNV'])->first(['MaNV', 'MaCS', 'TrangThai']);
            if (!$employee || $employee->TrangThai !== 'Dang lam' || (int) $employee->MaCS !== (int) $table->MaCS) {
                throw ValidationException::withMessages(['MaNV' => 'Nhân viên không hoạt động hoặc không thuộc cơ sở của bàn.']);
            }

            $existing = DB::table('PHIEU_ORDER')->where('MaBan', $data['MaBan'])
                ->whereIn('TrangThai', self::ACTIVE_ORDER_STATUSES)
                ->orderByDesc('MaOrder')->lockForUpdate()->first();

            if ($existing) {
                return ['MaOrder' => $existing->MaOrder, 'DaTonTai' => true];
            }

            $booking = DiningState::current([$table->MaBan])->lockForUpdate()->first();
            if ($table->AreaStatus !== 'Dang hoat dong' || $table->TrangThai === 'Dang giu cho' ||
                ($booking && $booking->TrangThai !== 'Khach da den')) {
                throw ValidationException::withMessages(['MaBan' => 'Khu vực ngừng hoạt động hoặc bàn đang giữ chỗ. Hãy đối chiếu phiếu và nhận khách trước.']);
            }
            $id = DB::table('PHIEU_ORDER')->insertGetId([
                'MaCSLap' => $table->MaCS,
                'MaDatBan' => $booking?->MaDatBan,
                'MaBan' => $data['MaBan'],
                'MaNV' => $data['MaNV'],
                'ThoiGianTao' => now(),
                'TrangThai' => 'Dang mo',
            ], 'MaOrder');

            DB::table('BAN')->where('MaBan', $data['MaBan'])->update(['TrangThai' => 'Dang phuc vu']);
            return ['MaOrder' => $id, 'DaTonTai' => false];
        });

        return response()->json($result, $result['DaTonTai'] ? 200 : 201);
    }

    public function requestPayment(Request $request, int $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $order = DB::table('PHIEU_ORDER')->where('MaOrder', $id)->lockForUpdate()->first();
            abort_unless($order, 404);
            abort_unless($order->TrangThai === 'Da gui', 422, 'Chỉ yêu cầu thanh toán order đã gửi và chưa lập hóa đơn.');
            $lines = DB::table('CHI_TIET_ORDER')->where('MaOrder', $id)
                ->where('TrangThaiMon', '<>', 'Da huy')->lockForUpdate()->get();
            abort_if($lines->isEmpty() || $lines->contains(fn ($line) => $line->ChuaGui || $line->TrangThaiMon !== 'Hoan tat'),
                422, 'Hãy hoàn tất món và xử lý món nháp trước khi yêu cầu thanh toán.');
            if (!$order->YeuCauThanhToanLuc) {
                DB::table('PHIEU_ORDER')->where('MaOrder', $id)->update([
                    'YeuCauThanhToanLuc' => now(), 'NguoiYeuCau' => $request->user()->MaNV,
                ]);
                $this->writeLog('Yeu cau thanh toan', 'PHIEU_ORDER', "Yêu cầu thanh toán order #$id.");
            }
            return response()->json(['message' => 'Đã gửi yêu cầu thanh toán đến thu ngân.']);
        }, 3);
    }

    public function show(int $id)
    {
        $order = DB::table('PHIEU_ORDER as po')
            ->join('BAN as b', 'b.MaBan', '=', 'po.MaBan')
            ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
            ->join('NHAN_VIEN as nv', 'nv.MaNV', '=', 'po.MaNV')
            ->where('po.MaOrder', $id)
            ->first([
                'po.MaOrder', 'po.MaBan', 'po.MaNV', 'po.ThoiGianTao', 'po.TrangThai', 'po.YeuCauThanhToanLuc',
                'b.SoBan', 'kv.TenKV', 'kv.MaCS', 'nv.HoTen as NhanVienPhuTrach'
            ]);

        abort_unless($order, 404, 'Không tìm thấy order.');

        $details = DB::table('CHI_TIET_ORDER as ct')
            ->join('MON as m', 'm.MaMon', '=', 'ct.MaMon')
            ->join('DANH_MUC_MON as dm', 'dm.MaDM', '=', 'm.MaDM')
            ->where('ct.MaOrder', $id)
            ->orderBy('ct.MaCTOrder')
            ->get([
                'ct.MaCTOrder', 'ct.MaMon', 'm.TenMon', 'dm.TenDM', 'ct.ChuaGui', 'ct.PhienBan', DB::raw('COALESCE(ct.NoiNhan, dm.NoiCheBien) as NoiCheBien'),
                'ct.SoLuong', 'ct.DonGia', 'ct.GhiChu', 'ct.TrangThaiMon',
                'ct.ThoiGianNhan', 'ct.ThoiGianBatDauCheBien', 'ct.ThoiGianHoanTat',
                DB::raw('(ct.SoLuong * ct.DonGia) as ThanhTien')
            ]);

        $order->ChiTiet = $details;
        $order->TongSoLuong = $details->where('TrangThaiMon', '<>', 'Da huy')->sum('SoLuong');
        $order->TamTinh = $details->where('TrangThaiMon', '<>', 'Da huy')->sum(fn ($item) => (float) $item->ThanhTien);

        return response()->json($order);
    }

    public function addItem(Request $request, int $id)
    {
        $data = $request->validate([
            'MaMon' => ['required', 'integer', 'exists:MON,MaMon'],
            'SoLuong' => ['required', 'integer', 'min:1', 'max:999'],
            'GhiChu' => ['nullable', 'string', 'max:1000'],
            'MaYeuCau' => ['required', 'string', 'max:80'],
        ]);

        $detailId = DB::transaction(function () use ($id, $data) {
            $order = DB::table('PHIEU_ORDER')->where('MaOrder', $id)->lockForUpdate()->first();
            abort_unless($order, 404, 'Không tìm thấy order.');
            $duplicate = DB::table('CHI_TIET_ORDER')->where('MaYeuCau', $data['MaYeuCau'])->first();
            if ($duplicate) {
                abort_unless((int)$duplicate->MaOrder === $id && (int)$duplicate->MaMon === (int)$data['MaMon']
                    && (int)$duplicate->SoLuong === (int)$data['SoLuong'] && $duplicate->GhiChu === ($data['GhiChu'] ?? null),
                    409, 'Mã đồng bộ đã dùng cho dòng khác.');
                return $duplicate->MaCTOrder;
            }
            if (!in_array($order->TrangThai, ['Dang mo', 'Da gui'], true)) {
                throw ValidationException::withMessages(['MaOrder' => 'Order đã kết thúc hoặc đang thanh toán, không thể thêm món.']);
            }

            $branchId = DB::table('BAN as b')->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
                ->where('b.MaBan', $order->MaBan)->value('kv.MaCS');

            $menuItem = DB::table('MON as m')
                ->join('DANH_MUC_MON as dm', 'dm.MaDM', '=', 'm.MaDM')
                ->join('GIA_MON_CO_SO as g', 'g.MaMon', '=', 'm.MaMon')
                ->where('m.MaMon', $data['MaMon'])
                ->where('g.MaCS', $branchId)
                ->where('m.TrangThai', 'Dang ban')
                ->where('dm.TrangThai', 'Dang hoat dong')
                ->where('g.TrangThaiBan', 'Dang ban')
                ->first(['m.MaMon', 'g.DonGia']);

            if (!$menuItem) {
                throw ValidationException::withMessages(['MaMon' => 'Món không bán hoặc chưa được thiết lập giá tại cơ sở này.']);
            }

            $payload = [
                'MaOrder' => $id,
                'MaMon' => $data['MaMon'],
                'SoLuong' => $data['SoLuong'],
                'DonGia' => $menuItem->DonGia,
                'GhiChu' => $data['GhiChu'] ?? null,
                'TrangThaiMon' => 'Cho che bien',
                'ChuaGui' => true,
                'ThoiGianNhan' => null,
                'MaYeuCau' => $data['MaYeuCau'] ?? null,
            ];

            DB::table('PHIEU_ORDER')->where('MaOrder', $id)->update(['YeuCauThanhToanLuc' => null, 'NguoiYeuCau' => null]);
            return DB::table('CHI_TIET_ORDER')->insertGetId($payload, 'MaCTOrder');
        });

        return response()->json(['message' => 'Đã thêm món vào order.', 'MaCTOrder' => $detailId], 201);
    }

    /** UC2.3: Sửa món đang chờ hoặc món Bếp/Bar đã nhận với phê duyệt. */
    public function updateItem(Request $request, int $id, int $detailId)
    {
        $data = $request->validate([
            'SoLuong' => ['required', 'integer', 'min:1', 'max:999'],
            'GhiChu' => ['nullable', 'string', 'max:1000'],
            'MaNVDuyet' => ['nullable', 'integer', 'exists:NHAN_VIEN,MaNV'],
            'PhienBan' => ['required','integer','min:1'],
            'LyDo' => ['required','string','max:255'],
            'MatKhauNVDuyet' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($id, $detailId, $data) {
            $order = DB::table('PHIEU_ORDER')
                ->where('MaOrder', $id)->lockForUpdate()->first();
            abort_unless($order, 404, 'Không tìm thấy order.');
            $this->assertOrderEditable($order);

            $line = DB::table('CHI_TIET_ORDER')
                ->where('MaOrder', $id)->where('MaCTOrder', $detailId)
                ->lockForUpdate()->first();
            abort_unless($line, 404, 'Không tìm thấy món trong order.');

            abort_if((int)$line->PhienBan !== (int)$data['PhienBan'], 409,
                'Dòng món đã thay đổi. Hãy tải lại trước khi thao tác.');
            $this->assertLineEditable($line);
            $managerId = $this->validateManagerForLine(
                $order, $line, $data['MaNVDuyet'] ?? null, $data['MatKhauNVDuyet'] ?? null
            );
            $this->assertLineNotInInvoice($detailId);
            if ($order->YeuCauThanhToanLuc) {
                DB::table('PHIEU_ORDER')->where('MaOrder', $id)->update(['YeuCauThanhToanLuc' => null, 'NguoiYeuCau' => null]);
            }

            $updates = [
                'PhienBan' => $line->PhienBan + 1,
                'SoLuong' => (int) $data['SoLuong'],
                'GhiChu' => $data['GhiChu'] ?? null,
            ];
            if ($managerId !== null) {
                $updates['MaNVDuyet'] = $managerId;
            }
            DB::table('CHI_TIET_ORDER')
                ->where('MaCTOrder', $detailId)->update($updates);

            $this->writeLog(
                'Sua mon', 'CHI_TIET_ORDER',
                "Sửa món #{$line->MaMon} (chi tiết #{$detailId}), order #{$id}; "
                . "số lượng {$line->SoLuong} -> {$updates['SoLuong']}; "
                . 'người duyệt: ' . ($managerId ?? 'không yêu cầu') . '; lý do: ' . $data['LyDo']
            );
        });

        return response()->json(['message' => 'Đã cập nhật món trong order.']);
    }

    /** UC2.3: Hủy mềm món và lưu nhật ký trong cùng giao dịch. */
    public function removeItem(Request $request, int $id, int $detailId)
    {
        $data = $request->validate([
            'MaNVDuyet' => ['nullable', 'integer', 'exists:NHAN_VIEN,MaNV'],
            'PhienBan' => ['required','integer','min:1'],
            'LyDo' => ['required','string','max:255'],
            'MatKhauNVDuyet' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($id, $detailId, $data) {
            $order = DB::table('PHIEU_ORDER')
                ->where('MaOrder', $id)->lockForUpdate()->first();
            abort_unless($order, 404, 'Không tìm thấy order.');
            $this->assertOrderEditable($order);

            $line = DB::table('CHI_TIET_ORDER')
                ->where('MaOrder', $id)->where('MaCTOrder', $detailId)
                ->lockForUpdate()->first();
            abort_unless($line, 404, 'Không tìm thấy món trong order.');

            abort_if((int)$line->PhienBan !== (int)$data['PhienBan'], 409,
                'Dòng món đã thay đổi. Hãy tải lại trước khi thao tác.');
            if ($line->TrangThaiMon !== 'Hoan tat') $this->assertLineEditable($line);
            $managerId = $this->validateManagerForLine(
                $order, $line, $data['MaNVDuyet'] ?? null, $data['MatKhauNVDuyet'] ?? null
            );
            $this->assertLineNotInInvoice($detailId);
            if ($order->YeuCauThanhToanLuc) {
                DB::table('PHIEU_ORDER')->where('MaOrder', $id)->update(['YeuCauThanhToanLuc' => null, 'NguoiYeuCau' => null]);
            }

            DB::table('CHI_TIET_ORDER')
                ->where('MaCTOrder', $detailId)->update([
                    'TrangThaiMon' => 'Da huy',
                    'PhienBan' => $line->PhienBan + 1,
                    'MaNVDuyet' => $managerId,
                ]);

            DB::table('PHIEU_XUAT_KHO')->where('MaCTOrder', $detailId)
                ->where('TrangThai', 'Cho xac nhan')->update(['TrangThai' => 'Da huy']);
            $this->writeLog(
                'Huy mon', 'CHI_TIET_ORDER',
                "Hủy món #{$line->MaMon} (chi tiết #{$detailId}), order #{$id}; "
                . 'người duyệt: ' . ($managerId ?? 'không yêu cầu') . '; lý do: ' . $data['LyDo']
            );
        });

        return response()->json(['message' => 'Đã hủy món trong order.']);
    }

    private function assertOrderEditable(object $order): void
    {
        if (!in_array($order->TrangThai, ['Dang mo', 'Da gui'], true)) {
            throw ValidationException::withMessages([
                'MaOrder' => 'Chỉ được sửa/hủy món khi order đang mở hoặc đã gửi Bếp/Bar.',
            ]);
        }
    }

    private function assertLineEditable(object $line): void
    {
        if (in_array($line->TrangThaiMon, ['Da huy', 'Hoan tat'], true)) {
            throw ValidationException::withMessages([
                'TrangThaiMon' => 'Món đã hoàn tất hoặc đã hủy, không thể sửa/hủy.',
            ]);
        }
        if (!in_array($line->TrangThaiMon, [
            'Cho che bien', 'Da nhan', 'Dang che bien'
        ], true)) {
            throw ValidationException::withMessages([
                'TrangThaiMon' => 'Trạng thái món không hợp lệ để sửa/hủy.',
            ]);
        }
    }

    /** Bắt buộc giám sát cùng cơ sở cho món đã nhận hoặc đang chế biến. */
    private function validateManagerForLine(
        object $order,
        object $line,
        ?int $managerId,
        ?string $managerPassword = null
    ): ?int {
        if (!in_array($line->TrangThaiMon, ['Da nhan', 'Dang che bien', 'Hoan tat'], true)) {
            return null;
        }
        if (!$managerId) {
            throw ValidationException::withMessages([
                'MaNVDuyet' => 'Món đã nhận/đang chế biến phải có Giám sát hoặc Quản lý duyệt.',
            ]);
        }

        $branchId = DB::table('BAN as b')
            ->join('KHU_VUC as kv', 'kv.MaKV', '=', 'b.MaKV')
            ->where('b.MaBan', $order->MaBan)->value('kv.MaCS');

        $manager = DB::table('NHAN_VIEN as nv')
            ->join('VI_TRI as vt', 'vt.MaVT', '=', 'nv.MaVT')
            ->where('nv.MaNV', $managerId)
            ->first(['nv.MaCS', 'nv.TrangThai', 'vt.TenVT']);

        $position = $manager ? Str::ascii(mb_strtolower((string) $manager->TenVT, 'UTF-8')) : '';
        $isSupervisor = str_contains($position, 'giam sat')
            || str_contains($position, 'quan ly')
            || str_contains($position, 'truong ca');

        if (!$manager || $manager->TrangThai !== 'Dang lam'
            || (int) $manager->MaCS !== (int) $branchId || !$isSupervisor) {
            throw ValidationException::withMessages([
                'MaNVDuyet' => 'Người duyệt phải là Giám sát/Quản lý đang làm tại cùng cơ sở.',
            ]);
        }
        // TASK 8: người dùng không thể giả mạo người duyệt chỉ bằng MaNV.
        $loggedIn = request()->user();
        if ($loggedIn && (int) $loggedIn->MaNV !== (int) $managerId) {
            $approver = DB::table('TAI_KHOAN')->where('MaNV', $managerId)
                ->where('TrangThai', 'Hoat dong')->first();
            if (!$approver || !$managerPassword ||
                !Hash::check($managerPassword, $approver->MatKhauHash)) {
                throw ValidationException::withMessages([
                    'MatKhauNVDuyet' => 'Người duyệt phải xác nhận bằng mật khẩu tài khoản Giám sát.',
                ]);
            }
        }
        return $managerId;
    }

    private function assertLineNotInInvoice(int $detailId): void
    {
        if (DB::table('CT_HOA_DON')
            ->where('MaCTOrder', $detailId)->exists()) {
            throw ValidationException::withMessages([
                'MaCTOrder' => 'Món đã phát sinh chi tiết hóa đơn; không thể sửa/hủy trực tiếp.',
            ]);
        }
    }

    private function writeLog(string $action, string $object, string $details): void
    {
        DB::table('NHAT_KY')->insert([
            'ThoiGian' => now(),
            'HanhDong' => $action,
            'DoiTuong' => $object,
            'NoiDungThayDoi' => $details,
            'MaTK' => request()->user()?->getAuthIdentifier(),
        ]);
    }

    public function send(int $id)
    {
        DB::transaction(function () use ($id) {
            $order = DB::table('PHIEU_ORDER')->where('MaOrder', $id)
                ->lockForUpdate()->first();
            abort_unless($order, 404, 'Không tìm thấy order.');
            if (!in_array($order->TrangThai, ['Dang mo', 'Da gui'], true)) {
                throw ValidationException::withMessages([
                    'TrangThai' => 'Order không ở trạng thái có thể gửi.',
                ]);
            }

            $hasItems = DB::table('CHI_TIET_ORDER')->where('MaOrder', $id)
                ->where('TrangThaiMon', '<>', 'Da huy')->exists();
            if (!$hasItems) {
                throw ValidationException::withMessages([
                    'ChiTiet' => 'Order chưa có món hợp lệ.',
                ]);
            }

            $drafts = DB::table('CHI_TIET_ORDER as ct')
                ->join('MON as m', 'm.MaMon', '=', 'ct.MaMon')
                ->join('DANH_MUC_MON as dm', 'dm.MaDM', '=', 'm.MaDM')
                ->where('ct.MaOrder', $id)->where('ct.TrangThaiMon', '<>', 'Da huy')
                ->where('ct.ChuaGui', true)->lockForUpdate()
                ->get(['ct.MaCTOrder','ct.MaMon','ct.DonGia','dm.NoiCheBien','dm.TrangThai as DanhMuc','m.TrangThai']);
            $sentLines = $drafts->count();
            if (!$sentLines && $order->TrangThai === 'Da gui') return;
            $branch = $order->MaCSLap ?? DB::table('BAN as b')->join('KHU_VUC as k','k.MaKV','=','b.MaKV')
                ->where('b.MaBan', $order->MaBan)->value('k.MaCS');
            $prices = DB::table('GIA_MON_CO_SO')->whereIn('MaMon', $drafts->pluck('MaMon'))
                ->where('MaCS', $branch)->where('TrangThaiBan', 'Dang ban')
                ->lockForUpdate()->get()->keyBy('MaMon');
            foreach ($drafts as $draft) {
                $price = $prices->get($draft->MaMon);
                if (!$price || $draft->TrangThai !== 'Dang ban' || $draft->DanhMuc !== 'Dang hoat dong'
                    || (float) $draft->DonGia !== (float) $price->DonGia) {
                    throw ValidationException::withMessages(['ChiTiet' => "Món #$draft->MaMon đã đổi giá hoặc ngừng bán. Hãy bỏ dòng nháp và chọn lại."]);
                }
            }
            foreach ($drafts->groupBy('NoiCheBien') as $department => $tickets) {
                DB::table('CHI_TIET_ORDER')->whereIn('MaCTOrder', $tickets->pluck('MaCTOrder'))
                    ->update(['ChuaGui' => false, 'NoiNhan' => $department, 'PhienBan' => DB::raw('PhienBan + 1')]);
            }
            DB::table('PHIEU_ORDER')->where('MaOrder', $id)->update(['TrangThai' => 'Da gui']);

            // Chỉ ghi ThoiGianNhan khi nhân viên Bếp/Bar thực sự bấm "Đã nhận".
            $this->writeLog('Gui order', 'PHIEU_ORDER',
                "Order #{$id}, bàn #{$order->MaBan}; " .
                "{$order->TrangThai} -> Da gui; {$sentLines} dòng món được chuyển tới Bếp/Bar.");
        });

        return response()->json(['message' => 'Đã gửi order đến Bếp/Bar.']);
    }

    public function cancel(Request $request, int $id)
    {
        $reason = $request->validate(['LyDo' => ['required','string','max:255']])['LyDo'];
        DB::transaction(function () use ($id, $reason) {
            $order = DB::table('PHIEU_ORDER')->where('MaOrder', $id)
                ->lockForUpdate()->first();
            abort_unless($order, 404, 'Không tìm thấy order.');
            $emptySent = $order->TrangThai === 'Da gui' && !DB::table('CHI_TIET_ORDER')
                ->where('MaOrder', $id)->where('TrangThaiMon','<>','Da huy')->lockForUpdate()->first();
            if ($order->TrangThai !== 'Dang mo' && !$emptySent) {
                throw ValidationException::withMessages([
                    'TrangThai' => 'Chỉ hủy order nháp hoặc order đã hủy hết món.',
                ]);
            }

            DB::table('CHI_TIET_ORDER')->where('MaOrder', $id)
                ->update(['TrangThaiMon' => 'Da huy']);
            DB::table('PHIEU_ORDER')->where('MaOrder', $id)
                ->update(['TrangThai' => 'Da huy']);
            if (!$order->MaDatBan) DB::table('BAN')->where('MaBan', $order->MaBan)
                ->where('TrangThai', 'Dang phuc vu')
                ->update(['TrangThai' => 'Trong']);

            $this->writeLog('Huy order', 'PHIEU_ORDER',
                "Order #{$id}, bàn #{$order->MaBan}; {$order->TrangThai} -> Da huy. Lý do: $reason");
        });

        return response()->json(['message' => 'Đã hủy order.']);
    }
}
