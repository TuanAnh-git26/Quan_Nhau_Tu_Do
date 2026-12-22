<?php

namespace Tests\Feature;

use App\Auth\TaiKhoanUser;
use Database\Seeders\Nhom8DemoSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Kiểm thử hồi quy theo Báo cáo Nhóm 8 v3.
 * Tuyệt đối chỉ chạy trên cơ sở dữ liệu riêng có tên kết thúc bằng "_test".
 * Chạy toàn bộ migration trên cơ sở dữ liệu thử trước khi chạy test.
 */
class ReportBusinessRulesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $database = DB::connection()->getDatabaseName();
        if (!is_string($database) || !str_ends_with($database, '_test')) {
            throw new RuntimeException(
                'CHẶN AN TOÀN: không chạy kiểm thử ghi dữ liệu trên database khác *_test. Database hiện tại: ' . $database
            );
        }
        $this->withHeaders([
            'Origin' => 'http://127.0.0.1:5173',
            'Accept' => 'application/json',
        ]);
    }

    public function test_demo_adds_linked_data_only_once(): void
    {
        $this->branch();
        $this->seed(RolePermissionSeeder::class);
        $tables = [
            'MON', 'DANH_MUC_MON', 'GIA_MON_CO_SO', 'BAN', 'KHU_VUC', 'DAT_BAN', 'DAT_BAN_BAN',
            'PHIEU_KHIEU_NAI', 'HOA_DON', 'THANH_TOAN', 'BAO_CAO_CUOI_CA', 'CT_HOA_DON',
            'NGUYEN_LIEU', 'DINH_MUC', 'NHA_CUNG_CAP', 'DON_DAT_HANG', 'PHIEU_NHAP_KHO',
            'PHIEU_XUAT_KHO', 'PHIEU_KIEM_KE', 'NHAN_VIEN', 'HOP_DONG', 'CHAM_CONG',
            'CA_LAM', 'BANG_LUONG', 'TAI_KHOAN', 'TICKET_HO_TRO', 'PHIEU_THU_CHI',
            'KHUYEN_MAI', 'KE_HOACH_NGAN_SACH',
        ];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->count();
        }
        $this->seed(Nhom8DemoSeeder::class);
        $this->seed(Nhom8DemoSeeder::class);
        foreach ($tables as $table) {
            $this->assertDatabaseCount($table, $before[$table] + 13);
        }
        $this->assertSame(13, DB::table('TAI_KHOAN')->where('TenDangNhap', 'like', 'm08%')
            ->where('TrangThai', 'Khoa')->count());
        $orders = DB::table('PHIEU_ORDER as o')->join('BAN as b', 'b.MaBan', '=', 'o.MaBan')
            ->where('b.SoBan', 'like', 'M08-%')->where('o.TrangThai', 'Da gui');
        $this->assertSame(13, $orders->count());
        $orders->join('CHI_TIET_ORDER as c', 'c.MaOrder', '=', 'o.MaOrder')
            ->join('MON as m', 'm.MaMon', '=', 'c.MaMon')->join('DANH_MUC_MON as d', 'd.MaDM', '=', 'm.MaDM');
        foreach (['Bep', 'Bar'] as $department) {
            $this->assertSame(13, (clone $orders)->where('d.NoiCheBien', $department)->count());
        }
        $this->assertSame(13, DB::table('HOA_DON as h')->join('THANH_TOAN as t', 't.MaHD', '=', 'h.MaHD')
            ->join('CT_HOA_DON as c', 'c.MaHD', '=', 'h.MaHD')->join('CA_LAM as ca', 'ca.MaCa', '=', 'h.MaCa')
            ->join('BAO_CAO_CUOI_CA as r', 'r.MaBC', '=', 'h.MaBC')->where('ca.TenCa', 'like', '%· M08')
            ->where('h.TrangThai', 'Da thanh toan')->where('t.TrangThaiGD', 'Thanh cong')
            ->whereColumn('h.TongTien', 't.SoTien')->whereColumn('h.TongTien', 'c.ThanhTien')
            ->whereRaw('r.TienMat + r.KhongTienMat = t.SoTien')
            ->whereRaw('DATE(t.ThoiGian) = r.NgayCa AND TIME(t.ThoiGian) BETWEEN ca.GioVao AND ca.GioRa')->count());
    }

    public function test_demo_repairs_only_missing_sample_phones(): void
    {
        $this->branch();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(Nhom8DemoSeeder::class);
        $guests = DB::table('KHACH_HANG')->where('GhiChu', 'Khách mẫu M08')->orderBy('MaKH')->get();
        $this->assertCount(13, $guests->pluck('SDT')->unique());
        foreach ($guests as $guest) {
            $this->assertMatchesRegularExpression('/^[+][0-9]{11}$/', $guest->SDT);
        }
        DB::table('KHACH_HANG')->where('MaKH', $guests[0]->MaKH)->update(['SDT' => null]);
        DB::table('KHACH_HANG')->where('MaKH', $guests[1]->MaKH)->update(['SDT' => '0900000001']);
        $id = DB::table('KHACH_HANG')->insertGetId(['HoTen' => $guests[0]->HoTen], 'MaKH');
        $this->seed(Nhom8DemoSeeder::class);
        $this->assertDatabaseHas('KHACH_HANG', ['MaKH' => $guests[0]->MaKH, 'SDT' => $guests[0]->SDT]);
        $this->assertDatabaseHas('KHACH_HANG', ['MaKH' => $guests[1]->MaKH, 'SDT' => '0900000001']);
        $this->assertDatabaseHas('KHACH_HANG', ['MaKH' => $id, 'SDT' => null]);
    }

    public function test_dashboard_counts_active_suppliers_without_email_and_excludes_internal_supplier(): void
    {
        $branch = $this->branch();
        $this->signIn($this->identity($branch, ['UC4.1'], 'Kho'), $branch);
        $url = "/api/inventory/dashboard?MaCS=$branch";
        $before = $this->getJson($url)->assertOk()->json('SoNhaCungCap');
        DB::table('NHA_CUNG_CAP')->insert([
            ['TenNCC' => 'Không email', 'Email' => null, 'TrangThai' => 'Dang hop tac'],
            ['TenNCC' => 'Có email', 'Email' => 'sample@example.invalid', 'TrangThai' => 'Dang hop tac'],
            ['TenNCC' => 'Nội bộ', 'Email' => 'system-stocktake@local.invalid', 'TrangThai' => 'Dang hop tac'],
            ['TenNCC' => 'Đã ngừng', 'Email' => null, 'TrangThai' => 'Ngung hop tac'],
        ]);
        $this->getJson($url)->assertOk()->assertJsonPath('SoNhaCungCap', $before + 2);
    }

    private function branch(): int
    {
        return DB::table('CO_SO')->insertGetId([
            'TenCS' => 'Test integration ' . Str::random(12),
            'DiaChi' => 'Địa chỉ kiểm thử',
            'SDT' => null,
            'TrangThai' => 'Dang hoat dong',
        ], 'MaCS');
    }

    private function employee(int $branch, string $positionName = 'Phuc vu'): int
    {
        $title = $positionName . ' test ' . Str::random(10);
        $position = DB::table('VI_TRI')->insertGetId([
            'TenVT' => $title,
            'MoTa' => 'Dữ liệu kiểm thử',
        ], 'MaVT');
        return DB::table('NHAN_VIEN')->insertGetId([
            'HoTen' => 'Nhân viên kiểm thử ' . Str::random(7),
            'TrangThai' => 'Dang lam',
            'MaCS' => $branch,
            'MaVT' => $position,
            'NgayVaoLam' => now()->toDateString(),
        ], 'MaNV');
    }

    private function identity(int $branch, array $permissions, string $roleName = 'Phuc vu', ?int $employeeId = null): array
    {
        DB::table('VAI_TRO')->insertOrIgnore([
            'TenVaiTro' => $roleName,
            'MoTaQuyen' => 'Vai trò chạy kiểm thử',
        ]);
        $role = (int) DB::table('VAI_TRO')->where('TenVaiTro', $roleName)->value('MaVaiTro');
        foreach ($permissions as $uc) {
            DB::table('PHAN_QUYEN')->insertOrIgnore(['MaVaiTro' => $role, 'MaUC' => $uc]);
        }
        $employeeId ??= $this->employee($branch, $roleName);
        $password = 'Only-for-tests-!2345678';
        $hash = Hash::make($password);
        $account = DB::table('TAI_KHOAN')->insertGetId([
            'TenDangNhap' => 'test_' . Str::random(16),
            'MatKhauHash' => $hash,
            'MaVaiTro' => $role,
            'MaNV' => $employeeId,
            'TrangThai' => 'Hoat dong',
        ], 'MaTK');
        $record = DB::table('TAI_KHOAN as tk')
            ->join('VAI_TRO as vt', 'vt.MaVaiTro', '=', 'tk.MaVaiTro')
            ->join('NHAN_VIEN as nv', 'nv.MaNV', '=', 'tk.MaNV')
            ->where('tk.MaTK', $account)
            ->first(['tk.*', 'vt.TenVaiTro', 'nv.MaCS', 'nv.HoTen']);

        return [
            'user' => new TaiKhoanUser((array) $record),
            'account' => $account,
            'employee' => $employeeId,
            'password' => $password,
            'hash' => $hash,
        ];
    }

    private function signIn(array $identity, int $branch): void
    {
        // Mỗi lần signIn trong test có thể chuyển sang tài khoản khác.
        // Xóa session password_hash_web của tài khoản trước để middleware
        // AuthenticateSession không hiểu nhầm đây là phiên bị đổi mật khẩu.
        $this->flushSession();

        // Sanctum guard có thể giữ user đã resolve từ request trước trong cùng test.
        // Xóa cache guard để request kế tiếp resolve lại đúng tài khoản vừa actingAs.
        $this->app['auth']->forgetGuards();

        $this->actingAs($identity['user'], 'web');
        $this->withSession([
            'qntd_branch_id' => $branch,
            'qntd_password_fingerprint' => hash('sha256', $identity['hash']),
        ]);
    }

    private function table(int $branch): int
    {
        $area = DB::table('KHU_VUC')->insertGetId([
            'TenKV' => 'Test ' . Str::random(10),
            'MaCS' => $branch,
            'TrangThai' => 'Dang hoat dong',
        ], 'MaKV');
        return DB::table('BAN')->insertGetId([
            'SoBan' => 'T' . Str::random(7),
            'SoCho' => 10,
            'MaKV' => $area,
            'TrangThai' => 'Trong',
        ], 'MaBan');
    }

    private function order(int $table, int $employee, string $status = 'Da gui'): int
    {
        return DB::table('PHIEU_ORDER')->insertGetId([
            'MaBan' => $table,
            'MaNV' => $employee,
            'ThoiGianTao' => now(),
            'TrangThai' => $status,
        ], 'MaOrder');
    }

    private function orderLine(int $order, string $status = 'Cho che bien'): int
    {
        $category = DB::table('DANH_MUC_MON')->insertGetId([
            'TenDM' => 'Danh mục test ' . Str::random(12),
            'NoiCheBien' => 'Bep',
            'TrangThai' => 'Dang hoat dong',
        ], 'MaDM');
        $item = DB::table('MON')->insertGetId([
            'TenMon' => 'Món thử',
            'DonViTinh' => 'Đĩa',
            'MaDM' => $category,
            'TrangThai' => 'Dang ban',
        ], 'MaMon');
        return DB::table('CHI_TIET_ORDER')->insertGetId([
            'MaOrder' => $order,
            'MaMon' => $item,
            'SoLuong' => 1,
            'DonGia' => 10000,
            'TrangThaiMon' => $status,
            'ThoiGianNhan' => now(),
            'ThoiGianBatDauCheBien' => $status === 'Dang che bien' ? now() : null,
        ], 'MaCTOrder');
    }

    public function test_duplicate_reservation_time_is_rejected(): void
    {
        $branch = $this->branch();
        $identity = $this->identity($branch, ['UC1.1']);
        $this->signIn($identity, $branch);
        $table = $this->table($branch);
        $start = now()->addDays(2)->setTime(18, 0);
        $request = [
            'HoTen' => 'Khách kiểm thử', 'SDT' => '0900000000', 'MaCS' => $branch,
            'MaBan' => [$table], 'MaNV' => $identity['employee'],
            'ThoiGianDen' => $start->format('Y-m-d H:i:s'),
            'ThoiGianKetThucDuKien' => $start->copy()->addHours(2)->format('Y-m-d H:i:s'),
            'SoNguoi' => 2,
        ];
        $this->postJson('/api/reservations', $request)->assertCreated();
        $request['ThoiGianDen'] = $start->copy()->addMinutes(30)->format('Y-m-d H:i:s');
        $request['ThoiGianKetThucDuKien'] = $start->copy()->addHours(2)->format('Y-m-d H:i:s');
        $this->postJson('/api/reservations', $request)->assertUnprocessable();
        $this->assertSame(1, DB::table('DAT_BAN_BAN')->where('MaBan', $table)->count());
        $this->assertSame(1, DB::table('NHAT_KY')->where('HanhDong', 'Tao dat ban')
            ->where('MaTK', $identity['account'])->count());
    }

    public function test_only_one_active_order_can_exist_per_table(): void
    {
        $branch = $this->branch();
        $identity = $this->identity($branch, ['UC2.2']);
        $this->signIn($identity, $branch);
        $table = $this->table($branch);
        $payload = ['MaBan' => $table, 'MaNV' => $identity['employee']];
        $this->postJson('/api/orders', $payload)->assertCreated();
        $this->postJson('/api/orders', $payload)->assertOk()->assertJsonPath('DaTonTai', true);
        $this->assertSame(1, DB::table('PHIEU_ORDER')->where('MaBan', $table)
            ->whereIn('TrangThai', ['Dang mo', 'Da gui', 'Dang thanh toan'])->count());
    }

    public function test_duplicate_payment_request_does_not_create_two_transactions(): void
    {
        $branch = $this->branch();
        $identity = $this->identity($branch, ['UC5.2', 'UC5.4']);
        $this->signIn($identity, $branch);
        $table = $this->table($branch);
        $order = $this->order($table, $identity['employee']);
        $this->orderLine($order, 'Hoan tat');
        $invoiceResponse = $this->postJson('/api/cashier/invoices', [
            'MaOrders' => [$order], 'MaNV' => $identity['employee'],
        ])->assertOk();
        $invoiceId = (int) $invoiceResponse->json('MaHD');
        $this->assertGreaterThan(0, $invoiceId);

        $code = 'test-' . Str::uuid();
        $payload = [
            'MaNV' => $identity['employee'], 'MaYeuCau' => $code,
            'HinhThuc' => 'QR', 'SoTien' => 10000,
        ];
        $this->postJson("/api/cashier/invoices/{$invoiceId}/payments", $payload)->assertCreated();
        $this->postJson("/api/cashier/invoices/{$invoiceId}/payments", $payload)->assertCreated();
        $this->assertSame(1, DB::table('THANH_TOAN')->where('MaYeuCau', $code)->count());
    }

    public function test_fifo_issue_uses_earliest_receipt_lot_first(): void
    {
        $branch = $this->branch();
        $identity = $this->identity($branch, ['UC4.3', 'UC4.4'], 'Kho');
        $this->signIn($identity, $branch);
        $supplier = DB::table('NHA_CUNG_CAP')->insertGetId([
            'TenNCC' => 'NCC kiểm thử ' . Str::random(7),
            'TrangThai' => 'Dang hop tac',
        ], 'MaNCC');
        $ingredient = DB::table('NGUYEN_LIEU')->insertGetId([
            'TenNL' => 'Nguyên liệu thử ' . Str::random(7),
            'DonViTinh' => 'kg', 'TonToiThieu' => 0, 'TrangThai' => 'Dang su dung',
        ], 'MaNL');
        $lots = [];
        foreach ([['2026-10-01 08:00:00', 3], ['2026-10-06 08:00:00', 5]] as [$date, $quantity]) {
            $receipt = DB::table('PHIEU_NHAP_KHO')->insertGetId([
                'NgayNhap' => $date, 'TrangThai' => 'Da xac nhan',
                'MaNCC' => $supplier, 'MaNV' => $identity['employee'],
                'MaCS' => $branch, 'ChungTuNguon' => 'Chứng từ thử',
            ], 'MaPN');
            $lots[] = DB::table('CT_PHIEU_NHAP')->insertGetId([
                'MaPN' => $receipt, 'MaNL' => $ingredient,
                'SoLuongNhap' => $quantity, 'SoLuongCon' => $quantity,
                'DonGia' => 50000, 'HanSuDung' => '2099-12-31',
            ], 'MaCTPN');
        }
        $draft = [
            'MaCS' => $branch, 'MaNV' => $identity['employee'],
            'items' => [['MaNL' => $ingredient, 'SoLuongThucTe' => 8, 'SoLuongSoSach' => 8]],
        ];
        $count = $this->postJson('/api/inventory/stocktakes', $draft)->assertCreated()->json('MaKK');
        $this->postJson('/api/inventory/issues', [
            'MaCS' => $branch, 'MaNV' => $identity['employee'], 'BoPhanNhan' => 'Bep',
            'items' => [['MaNL' => $ingredient, 'SoLuongXuat' => 4]],
        ])->assertCreated();
        $this->assertEquals(0, DB::table('CT_PHIEU_NHAP')->where('MaCTPN', $lots[0])->value('SoLuongCon'));
        $this->assertEquals(4, DB::table('CT_PHIEU_NHAP')->where('MaCTPN', $lots[1])->value('SoLuongCon'));
        $this->postJson("/api/inventory/stocktakes/$count/confirm")->assertUnprocessable();
        $this->assertDatabaseHas('PHIEU_KIEM_KE', ['MaKK' => $count, 'TrangThai' => 'Nhap']);
        $this->assertEquals(4, DB::table('CT_PHIEU_NHAP')->where('MaNL', $ingredient)->sum('SoLuongCon'));
        $this->postJson('/api/inventory/stocktakes', $draft)->assertUnprocessable();
        $draft['items'][0]['SoLuongSoSach'] = 4;
        $fresh = $this->postJson('/api/inventory/stocktakes', $draft)->assertCreated()->json('MaKK');
        $this->postJson("/api/inventory/stocktakes/$fresh/confirm")->assertSuccessful();
        // Tổng lại bằng 8 nhưng các lô đã thay đổi.
        $this->postJson("/api/inventory/stocktakes/$count/confirm")->assertUnprocessable();
    }

    public function test_cooking_item_cancellation_requires_supervisor_and_records_audit(): void
    {
        $branch = $this->branch();
        $waiter = $this->identity($branch, ['UC2.3']);
        $this->signIn($waiter, $branch);
        $table = $this->table($branch);
        $order = $this->order($table, $waiter['employee']);
        $line = $this->orderLine($order, 'Dang che bien');
        $url = "/api/orders/{$order}/items/{$line}";
        $reason = ['PhienBan'=>1,'LyDo'=>'Khách đổi món'];
        $this->deleteJson($url,$reason)->assertUnprocessable();
        $supervisorEmployee = $this->employee($branch, 'Giam sat');
        $supervisor = $this->identity($branch, ['UC2.3'], 'Giam sat', $supervisorEmployee);
        $this->deleteJson($url, $reason + ['MaNVDuyet' => $supervisorEmployee])->assertUnprocessable();
        $this->deleteJson($url, $reason + [
            'MaNVDuyet' => $supervisorEmployee,
            'MatKhauNVDuyet' => $supervisor['password'],
        ])->assertOk();
        $this->assertDatabaseHas('CHI_TIET_ORDER', [
            'MaCTOrder' => $line, 'TrangThaiMon' => 'Da huy', 'MaNVDuyet' => $supervisorEmployee,
        ]);
        $this->assertSame(1, DB::table('NHAT_KY')->where('HanhDong', 'Huy mon')
            ->where('DoiTuong', 'CHI_TIET_ORDER')->where('MaTK', $waiter['account'])->count());
    }

    public function test_complaint_is_scoped_by_branch_and_supervisor_follows_workflow(): void
    {
        $branch = $this->branch();
        $otherBranch = $this->branch();
        $waiter = $this->identity($branch, ['UC2.5'], 'Phuc vu');
        $this->signIn($waiter, $branch);
        $table = $this->table($branch);
        $foreignTable = $this->table($otherBranch);
        $this->getJson("/api/complaints?MaCS=$branch")->assertOk()->assertJsonPath('canCreate', true);

        $this->postJson('/api/complaints', [
            'MaBan' => $foreignTable, 'MoTa' => 'Khách phản ánh lâu nhận món',
        ])->assertUnprocessable();

        $response = $this->postJson('/api/complaints', [
            'MaBan' => $table, 'MoTa' => 'Khách phản ánh lâu nhận món',
        ])->assertCreated();
        $complaintId = (int) $response->json('data.MaKN');
        $this->assertGreaterThan(0, $complaintId);
        $this->putJson("/api/complaints/{$complaintId}", [
            'TrangThai' => 'Dang xu ly',
        ])->assertForbidden();

        $supervisor = $this->identity($branch, ['UC2.5'], 'Giam sat');
        $this->signIn($supervisor, $branch);
        $url = "/api/complaints/{$complaintId}";
        $this->putJson($url, ['TrangThai' => 'Da dong'])->assertUnprocessable();
        $this->putJson($url, [
            'TrangThai' => 'Dang xu ly', 'HuongXuLy' => 'Đã trao đổi với khách',
        ])->assertOk();
        $this->putJson($url, [
            'TrangThai' => 'Da xu ly', 'HuongXuLy' => 'Đã điều chỉnh quy trình phục vụ',
        ])->assertOk();
        $this->putJson($url, [
            'TrangThai' => 'Da dong', 'HuongXuLy' => 'Khách xác nhận đã giải quyết',
        ])->assertOk();
        $this->assertDatabaseHas('PHIEU_KHIEU_NAI', [
            'MaKN' => $complaintId, 'MaBan' => $table, 'TrangThai' => 'Da dong',
        ]);
        $this->assertSame(4, DB::table('NHAT_KY')
            ->where('DoiTuong', 'PHIEU_KHIEU_NAI')->count());
    }

    public function test_uc61_cannot_read_payroll_but_uc64_can(): void
    {
        $branch = $this->branch();
        $role = 'Only UC6.1 ' . Str::random(8);
        $hr = $this->identity($branch, ['UC6.1'], $role);
        $this->signIn($hr, $branch);
        $this->getJson('/api/hr/positions')->assertOk();
        $this->getJson('/api/hr/payrolls?MaCS=' . $branch)->assertForbidden();
        $finance = $this->identity($branch, ['UC6.4'], 'Only UC6.4 ' . Str::random(8));
        $this->signIn($finance, $branch);
        $this->getJson('/api/hr/payrolls?MaCS=' . $branch)->assertOk();
    }
    public function test_po_approval_is_bound_to_director_session(): void
    {
        $branch = $this->branch();
        $buyer = $this->identity($branch, ['UC4.7'], 'Mua hang');
        $director = $this->identity($branch, ['UC4.7'], 'Ban giam doc');
        $supplier = DB::table('NHA_CUNG_CAP')->insertGetId(['TenNCC'=>'NCC'], 'MaNCC');
        $po = DB::table('DON_DAT_HANG')->insertGetId([
            'MaNV'=>$buyer['employee'], 'MaCS'=>$branch, 'MaNCC'=>$supplier,
            'TrangThai'=>'Cho duyet',
        ], 'MaPO');
        $url = "/api/inventory/purchase-orders/$po/approve";
        $this->signIn($buyer, $branch);
        $this->getJson('/api/inventory/director-summary')->assertForbidden();
        $this->postJson($url, ['MaNVDuyet'=>$director['employee']])->assertForbidden();
        $this->signIn($director, $branch);
        $this->getJson('/api/inventory/director-summary')->assertOk()->assertJsonPath('POChoDuyet', 1);
        $this->getJson('/api/inventory/dashboard')->assertForbidden();
        $this->getJson('/api/inventory/purchase-orders?TrangThai=Cho%20duyet&summary=1')
            ->assertOk()->assertJsonPath('0.MaPO', $po);
        $this->postJson($url, ['MaNVDuyet'=>$buyer['employee']])->assertOk();
        $this->assertDatabaseHas('DON_DAT_HANG', ['MaPO'=>$po, 'MaNVDuyet'=>$director['employee']]);
    }

    public function test_kitchen_request_is_issued_once_by_stockroom(): void
    {
        $branch = $this->branch();
        $cook = $this->identity($branch, ['UC3.3'], 'Bep');
        $stock = $this->identity($branch, ['UC4.3'], 'Kho');
        $supplier = DB::table('NHA_CUNG_CAP')->insertGetId(['TenNCC'=>'NCC'], 'MaNCC');
        $ingredient = DB::table('NGUYEN_LIEU')->insertGetId(['TenNL'=>'Gạo','DonViTinh'=>'kg'], 'MaNL');
        $receipt = DB::table('PHIEU_NHAP_KHO')->insertGetId([
            'MaNV'=>$stock['employee'], 'MaNCC'=>$supplier, 'MaCS'=>$branch, 'TrangThai'=>'Da xac nhan',
        ], 'MaPN');
        $lot = DB::table('CT_PHIEU_NHAP')->insertGetId([
            'MaPN'=>$receipt, 'MaNL'=>$ingredient, 'SoLuongNhap'=>5, 'SoLuongCon'=>5, 'DonGia'=>100,
        ], 'MaCTPN');
        $this->signIn($cook, $branch);
        $id = $this->postJson('/api/bep-bar/issue-requests', [
            'items'=>[['MaNL'=>$ingredient,'SoLuongXuat'=>2]],
        ])->assertCreated()->json('MaPX');
        $url = "/api/inventory/issues/$id/confirm";
        $this->postJson($url)->assertForbidden();
        $this->assertDatabaseHas('CT_PHIEU_NHAP', ['MaCTPN'=>$lot,'SoLuongCon'=>5]);
        $this->signIn($stock, $branch);
        $this->postJson($url)->assertCreated();
        $this->postJson($url)->assertConflict();
        $this->assertDatabaseHas('CT_PHIEU_NHAP', ['MaCTPN'=>$lot,'SoLuongCon'=>3]);
        $this->assertDatabaseHas('PHIEU_XUAT_KHO', ['MaPX'=>$id,'MaNV'=>$cook['employee'],'MaNVDuyet'=>$stock['employee']]);
    }

    public function test_only_verified_gateway_result_closes_invoice(): void
    {
        $branch = $this->branch();
        $cashier = $this->identity($branch, ['UC5.2','UC5.3','UC5.4'], 'Thu ngan');
        $this->signIn($cashier, $branch);
        $order = $this->order($this->table($branch), $cashier['employee']);
        $this->orderLine($order, 'Hoan tat');
        $actor = ['MaNV'=>$cashier['employee']];
        $id = $this->postJson('/api/cashier/invoices', $actor + ['MaOrders'=>[$order]])->assertOk()->json('MaHD');
        $this->putJson("/api/cashier/invoices/$id/discount", $actor + [
            'MaNVDuyet'=>$cashier['employee'],'MatKhauNVDuyet'=>$cashier['password'],'LyDo'=>'Thử','SoTienGiam'=>100,
        ])->assertUnprocessable();
        $payload = $actor + ['MaYeuCau'=>(string)Str::uuid(),'SoTien'=>10000,'HinhThuc'=>'QR'];
        $url = "/api/cashier/invoices/$id/payments";
        $payment = $this->postJson($url,$payload)->assertCreated()->json('ThanhToan.MaTT');
        $confirm = "/api/cashier/payments/$payment/confirm";
        config(['restaurant.gateway'=>null]);
        $this->patchJson($confirm,['DaXacMinh'=>true,'TrangThaiGD'=>'Thanh cong'])->assertStatus(503);
        config(['restaurant.gateway'=>'https://adapter.test/status','restaurant.token'=>'demo']);
        $result = ['MaYeuCau'=>$payload['MaYeuCau'],'MaGiaoDichCong'=>(string)Str::uuid(),
            'TienTe'=>'VND','TrangThaiGD'=>'Thanh cong','SoTien'=>10000];
        \Illuminate\Support\Facades\Http::fake([
            'adapter.test/*'=>\Illuminate\Support\Facades\Http::sequence()
                ->push(['SoTien'=>100]+$result)->push($result),
        ]);
        $this->patchJson($confirm)->assertConflict();
        $this->assertDatabaseHas('THANH_TOAN',['MaTT'=>$payment,'TrangThaiGD'=>'Cho doi soat']);
        $this->patchJson($confirm)->assertOk();
        $this->postJson($url,$payload)->assertCreated();
        $this->assertDatabaseHas('HOA_DON',['MaHD'=>$id,'TrangThai'=>'Da thanh toan']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('HOA_DON')->where('MaHD',$id)->update(['TongTien'=>1]);
    }
    public function test_two_drafts_cannot_exceed_po(): void
    {
        $branch = $this->branch();
        $identity = $this->identity($branch, ["UC4.2"], "Kho");
        $this->signIn($identity, $branch);
        $supplier = DB::table('NHA_CUNG_CAP')->insertGetId([
            'TenNCC' => 'NCC kiểm thử ' . Str::random(7),
            'TrangThai' => 'Dang hop tac',
        ], 'MaNCC');
        $ingredient = DB::table('NGUYEN_LIEU')->insertGetId([
            'TenNL' => 'Nguyên liệu thử ' . Str::random(7),
            'DonViTinh' => 'kg', 'TonToiThieu' => 0, 'TrangThai' => 'Dang su dung',
        ], 'MaNL');
        $header = ['MaNCC'=>$supplier, 'MaCS'=>$branch, 'MaNV'=>$identity['employee']];
        $po = DB::table('DON_DAT_HANG')->insertGetId($header + ['TrangThai'=>'Da gui'], 'MaPO');
        DB::table('CT_DON_DAT_HANG')->insert(['MaPO'=>$po, 'MaNL'=>$ingredient, 'SoLuong'=>10, 'DonGia'=>100]);
        $body = $header + ['MaPO'=>$po, 'items'=>[['MaNL'=>$ingredient, 'SoLuongNhap'=>8, 'DonGia'=>100, 'DatChatLuong'=>true]]];
        $ids = [];
        for ($i=0; $i<2; $i++) {
            $ids[] = $this->postJson('/api/inventory/receipts', $body)->assertCreated()->json('MaPN');
        }
        foreach ($ids as $id) {
            $response = $this->postJson("/api/inventory/receipts/{$id}/confirm");
            if ($id === $ids[0]) { $response->assertOk(); } else { $this->assertContains($response->status(), [200,409,422]); }
        }
        $stock = DB::table('CT_PHIEU_NHAP')->whereIn('MaPN',$ids)->sum('SoLuongCon');
        $this->assertLessThanOrEqual(10, (float)$stock);
    }

    public function test_offline_order_replay_and_price_check(): void
    {
        $branch = $this->branch();
        $staff = $this->identity($branch,['UC2.2']);
        $this->signIn($staff,$branch);
        $line = $this->orderLine($this->order($this->table($branch),$staff['employee']));
        $dish = DB::table('CHI_TIET_ORDER')->where('MaCTOrder',$line)->value('MaMon');
        DB::table('GIA_MON_CO_SO')->insert(['MaMon'=>$dish,'MaCS'=>$branch,'DonGia'=>10000]);
        $table = $this->table($branch);
        $body = ['MaYeuCau'=>(string)Str::uuid(),'MaNV'=>$staff['employee'],'MaBan'=>$table,
            'items'=>[['MaMon'=>$dish,'SoLuong'=>2,'DonGia'=>9000]]];
        $this->postJson('/api/orders/offline',$body)->assertConflict();
        $this->assertDatabaseMissing('PHIEU_ORDER',['MaBan'=>$table]);
        $body['items'][0]['DonGia'] = 10000;
        $id = $this->postJson('/api/orders/offline',$body)->assertCreated()->json('MaOrder');
        $this->postJson('/api/orders/offline',$body)->assertOk()->assertJsonPath('MaOrder',$id);
        $this->assertSame(1, DB::table('CHI_TIET_ORDER')->where('MaOrder',$id)->count());
        $this->assertDatabaseHas('PHIEU_ORDER',['MaOrder'=>$id,'TrangThai'=>'Da gui']);
    }

    public function test_payroll_requires_accountant_and_complete_shift(): void
    {
        $branch = $this->branch();
        $hr = $this->identity($branch,['UC6.4','UC6.2'],'Nhan su');
        $accountant = $this->identity($branch,['UC6.4'],'Ke toan');
        $employee = $hr['employee'];
        $month = now()->startOfMonth()->toDateString();
        DB::table('HOP_DONG')->insert(['MaNV'=>$employee,'NgayBD'=>$month,'LoaiHD'=>'Test','LuongCoBan'=>100]);
        $id = DB::table('BANG_LUONG')->insertGetId([
            'MaNV'=>$employee,'KyLuong'=>$month,'LuongCoBan'=>100,'TrangThai'=>'Cho ke toan',
        ],'MaBL');
        $url = "/api/hr/payrolls/$id/approve";
        $this->signIn($hr,$branch);
        $this->postJson($url)->assertForbidden();
        $this->signIn($accountant,$branch);
        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('ChamCong');
        $shift = DB::table('CA_LAM')->insertGetId(['TenCa'=>'Sáng','MaCS'=>$branch,'GioVao'=>'08:00','GioRa'=>'12:00'],'MaCa');
        $record = DB::table('CHAM_CONG')->insertGetId(['MaNV'=>$employee,'MaCS'=>$branch,'MaCa'=>$shift,'Ngay'=>$month],'MaCC');
        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('ChamCong');
        DB::table('CHAM_CONG')->where('MaCC',$record)->update(['GioVao'=>"$month 08:00", 'GioRa'=>"$month 12:00"]);
        $second = DB::table('CA_LAM')->insertGetId([
            'TenCa' => 'Chiều', 'MaCS' => $branch, 'GioVao' => '13:00', 'GioRa' => '17:00',
        ]);
        DB::table('CHAM_CONG')->insert([
            'MaNV' => $employee, 'MaCS' => $branch, 'MaCa' => $second, 'Ngay' => $month,
            'GioVao' => "$month 13:00", 'GioRa' => "$month 18:00", 'TangCa' => 1,
        ]);
        $rows = $this->getJson("/api/hr/payrolls?MaCS=$branch&KyLuong=$month")->assertOk();
        $this->assertEquals(1, $rows->json('data.0.NgayCong'));
        $this->assertEquals(1, $rows->json('data.0.GioTangCa'));
        $this->postJson($url)->assertOk();
        $this->assertDatabaseHas('BANG_LUONG',['MaBL'=>$id,'TrangThai'=>'Da chot']);
        $this->signIn($hr,$branch);
        $this->patchJson("/api/hr/attendance/$record",['TangCa'=>5,'LyDo'=>'Thử khóa kỳ'])->assertUnprocessable()->assertJsonValidationErrors('KyLuong');
        $this->assertDatabaseHas('NHAT_KY',['MaTK'=>$accountant['account'],'HanhDong'=>'Chot bang luong']);
    }

    public function test_kitchen_counts_and_search_cover_all_pages(): void
    {
        $branch = $this->branch();
        $user = $this->identity($branch, ['UC3.1'], 'Bep');
        $this->signIn($user, $branch);
        $order = $this->order($this->table($branch), $user['employee']);
        for ($i = 0; $i < 11; $i++) {
            $line = $this->orderLine($order);
        }
        $dish = DB::table('CHI_TIET_ORDER')->where('MaCTOrder', $line)->value('MaMon');
        DB::table('MON')->where('MaMon', $dish)->update(['TenMon' => 'SpecialTestDish']);
        $url = "/api/bep-bar/orders?MaCS=$branch&BoPhan=Bep";
        $this->getJson($url)->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('counts.pending', 11);
        $this->getJson($url . '&board=1')->assertOk()->assertJsonCount(11, 'data')->assertJsonPath('departments.Bep', 11);
        $this->getJson($url . '&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.MaCTOrder', $line);
        $this->getJson($url . '&q=SpecialTestDish')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.MaCTOrder', $line);
    }

    public function test_vouchers_require_a_different_reviewer_and_draft_promotions_can_be_cancelled(): void
    {
        $branch = $this->branch();
        $maker = $this->identity($branch, ['UC7.1'], 'Ke toan');
        $other = $this->identity($branch, ['UC7.1'], 'Ke toan');
        $this->signIn($maker, $branch);
        $id = $this->postJson('/api/finance/vouchers', [
            'MaCS' => $branch, 'MaNV' => $maker['employee'], 'Loai' => 'Chi',
            'NoiDung' => 'Chi mua trà', 'SoTien' => 100000,
        ])->assertCreated()->json('MaPhieuThuChi');
        $url = "/api/finance/vouchers/$id/review";
        $review = ['TrangThai' => 'Da duyet', 'MaNVDuyet' => $maker['employee']];
        $this->postJson($url, $review)->assertUnprocessable();
        $review['MaNVDuyet'] = $other['employee'];
        $this->postJson($url, $review)->assertForbidden();
        $this->signIn($other, $branch);
        $this->postJson($url, $review)->assertOk();

        $marketing = $this->identity($branch, ['UC7.3'], 'Marketing');
        $this->signIn($marketing, $branch);
        $km = $this->postJson('/api/finance/promotions', [
            'TenKM' => 'Trà chiều', 'HinhThuc' => 'Phan tram', 'GiaTri' => 5,
            'NgayBD' => '2026-11-15', 'NgayKT' => '2026-12-15', 'NganSach' => 500000,
        ])->assertCreated()->json('MaKM');
        $this->postJson("/api/finance/promotions/$km/status", ['TrangThai' => 'Da huy'])->assertOk();
        $this->assertDatabaseHas('KHUYEN_MAI', ['MaKM' => $km, 'TrangThai' => 'Da huy']);
    }

    public function test_support_requires_assignment_and_feedback_before_closing(): void
    {
        $branch = $this->branch();
        $sender = $this->identity($branch, ['UC8.5'], 'Phuc vu');
        $tech = $this->identity($branch, ['UC8.5'], 'IT');
        $this->signIn($sender, $branch);
        $id = $this->postJson('/api/system/tickets', [
            'MaCS' => $branch, 'MucUuTien' => 'Thap', 'MoTaSuCo' => 'Kiểm tra máy in',
        ])->assertCreated()->json('data.MaTicket');
        $url = "/api/system/tickets/$id";
        $this->putJson($url, ['TrangThai' => 'Da dong'])->assertForbidden();
        $this->signIn($tech, $branch);
        $this->putJson($url, ['TrangThai' => 'Dang xu ly'])->assertUnprocessable();
        $this->putJson($url, ['TrangThai'=>'Dang xu ly','MaNVXuLy'=>$sender['employee']])->assertUnprocessable();
        $handler = ['MaNVXuLy' => $tech['employee']];
        $this->putJson($url, $handler + ['TrangThai' => 'Da dong'])->assertUnprocessable();
        $this->putJson($url, $handler + ['TrangThai' => 'Dang xu ly'])->assertOk();
        $this->putJson($url, $handler + ['TrangThai' => 'Cho phan hoi'])->assertOk();
        $this->signIn($sender, $branch);
        $row = $this->getJson('/api/system/tickets')->assertOk()->json('data.0');
        $this->assertNotEmpty($row['NguoiGui']);
        $this->assertNotEmpty($row['NguoiXuLy']);
        $this->putJson($url, ['TrangThai' => 'Da dong'])->assertOk();
        $this->assertDatabaseHas('TICKET_HO_TRO', $handler + ['MaTicket' => $id, 'TrangThai' => 'Da dong']);
        $this->putJson($url, ['TrangThai' => 'Dang xu ly'])->assertForbidden();
    }

    public function test_shift_handover_rejects_a_stale_cash_total(): void
    {
        $branch = $this->branch();
        $user = $this->identity($branch, ['UC5.6'], 'Thu ngan');
        $this->signIn($user, $branch);
        $shift = DB::table('CA_LAM')->insertGetId([
            'TenCa' => 'Sáng', 'MaCS' => $branch, 'GioVao' => '08:00', 'GioRa' => '12:00',
        ]);
        $data = ['MaCS' => $branch, 'MaCa' => $shift, 'NgayCa' => '2026-11-14',
            'MaNVBanGiao' => $user['employee'], 'TienMatThucTe' => 0, 'TienMatDuKien' => 100000];
        $this->postJson('/api/cashier/shift-reports', $data)->assertUnprocessable()->assertJsonValidationErrors('TienMatDuKien');
        $this->assertDatabaseMissing('BAO_CAO_CUOI_CA', ['MaCa' => $shift]);
        $data['TienMatDuKien'] = 0;
        $this->postJson('/api/cashier/shift-reports', $data)->assertSuccessful();
    }

    public function test_combined_capacity_and_booking_transitions(): void
    {
        $b = $this->branch();
        $who = $this->identity($b, ['UC1.1', 'UC2.2'], 'Phuc vu');
        $this->signIn($who, $b);
        $a = $this->table($b);
        $c = $this->table($b);
        DB::table('BAN')->whereIn('MaBan', [$a, $c])->update(['SoCho' => 4]);
        $q = ['MaCS' => $b, 'SoNguoi' => 6, 'ThoiGianDen' => now()->addMinute()->toDateTimeString(), 'ThoiGianKetThucDuKien' => now()->addHours(2)->toDateTimeString()];
        $this->getJson('/api/available-tables?'.http_build_query($q))->assertOk()->assertJsonCount(2);
        $this->postJson('/api/reservations', $q+['HoTen' => 'Lan', 'MaBan' => [$a, $c]])->assertJsonValidationErrors('SDT');
        $q['SDT']='0900000000';
        $id = $this->postJson('/api/reservations', $q+['HoTen' => 'Lan', 'MaBan' => [$a, $c], 'MaNV' => $who['employee']])->assertCreated()->json('MaDatBan');
        $url = "/api/reservations/$id/status";
        $this->travel(2)->minutes();
        foreach (['Da xac nhan', 'Khach da den'] as $st) $this->putJson($url, ['TrangThai' => $st])->assertOk();
        $this->assertDatabaseHas('BAN', ['MaBan' => $a, 'TrangThai' => 'Dang phuc vu']);
        $this->postJson('/api/orders', ['MaBan' => $a, 'MaNV' => $who['employee']])->assertCreated();
        $this->putJson($url, ['TrangThai' => 'Hoan tat'])->assertUnprocessable();
        $order = DB::table('PHIEU_ORDER')->where('MaDatBan', $id)->value('MaOrder');
        $this->assertNotNull($order);
        DB::table('PHIEU_ORDER')->where('MaOrder', $order)->update(['TrangThai' => 'Da huy']);
        $this->putJson($url, ['TrangThai' => 'Hoan tat'])->assertOk();
        $this->putJson($url, ['TrangThai' => 'Da xac nhan'])->assertUnprocessable();
        $this->travelBack();
    }

    public function test_busy_table_cannot_be_disabled_by_edit(): void
    {
        $b = $this->branch();
        $who = $this->identity($b, ['UC1.2'], 'Giam sat');
        $this->signIn($who, $b);
        $a = $this->table($b);
        $this->order($a, $who['employee']);
        DB::table('BAN')->where('MaBan', $a)->update(['TrangThai' => 'Dang phuc vu']);
        $t = DB::table('BAN')->where('MaBan', $a)->first();
        $this->deleteJson("/api/tables/$a")->assertUnprocessable();
        $this->putJson("/api/tables/$a", ['MaKV' => $t->MaKV, 'SoBan' => $t->SoBan, 'SoCho' => 4, 'TrangThai' => 'Ngung su dung'])->assertUnprocessable();
        $this->assertDatabaseHas('BAN', ['MaBan' => $a, 'TrangThai' => 'Dang phuc vu']);
    }

    public function test_category_change_keeps_sent_ticket_in_kitchen(): void
    {
        $b = $this->branch();
        $who = $this->identity($b, ['UC2.1'], 'Giam sat');
        $this->signIn($who, $b);
        $o = $this->order($this->table($b), $who['employee']);
        $line = $this->orderLine($o, 'Dang che bien');
        $m = DB::table('MON')->first();
        $d = DB::table('DANH_MUC_MON')->where('MaDM', $m->MaDM)->first();
        $payload = ['TenMon' => 'Cá hấp', 'MaDM' => $d->MaDM, 'TrangThai' => 'Dang ban', 'MaCS' => $b, 'DonViTinh' => 'Đĩa', 'DonGia' => 95000];
        $this->postJson('/api/menu-items', $payload)->assertUnprocessable()->assertJsonValidationErrors('TrangThaiBan');
        $this->putJson("/api/menu-items/$m->MaMon", $payload)->assertUnprocessable()->assertJsonValidationErrors('TrangThaiBan');
        $payload['TrangThaiBan']='Dang ban';
        $this->putJson("/api/menu-items/$m->MaMon", $payload)->assertOk();
        $this->putJson("/api/categories/$d->MaDM", ['TenDM' => $d->TenDM, 'NoiCheBien' => 'Bar', 'TrangThai' => 'Dang hoat dong'])->assertOk();
        $cook = $this->identity($b, ['UC3.1'], 'Bar');
        $this->signIn($cook, $b);
        $this->getJson("/api/bep-bar/orders?MaCS=$b&BoPhan=Bar")->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('CHI_TIET_ORDER', ['MaCTOrder' => $line, 'NoiNhan' => 'Bep']);
    }

    public function test_draft_send_retry_and_shortage_notification(): void
    {
        $b = $this->branch();
        $w = $this->identity($b, ['UC2.2', 'UC2.4'], 'Phuc vu');
        $this->signIn($w, $b);
        $o = $this->order($this->table($b), $w['employee']);
        $this->orderLine($o);
        $m = DB::table('MON')->value('MaMon');
        DB::table('GIA_MON_CO_SO')->insert(['MaMon' => $m, 'MaCS' => $b, 'DonGia' => 10000, 'TrangThaiBan' => 'Dang ban']);
        $line = $this->postJson("/api/orders/$o/items", ['MaMon' => $m, 'SoLuong' => 2, 'MaYeuCau' => Str::random(12)])->assertCreated()->json('MaCTOrder');
        $cook = $this->identity($b, ['UC3.1', 'UC3.2', 'UC3.3'], 'Bep');
        $this->signIn($cook, $b);
        $this->getJson("/api/bep-bar/orders?MaCS=$b")->assertOk()->assertJsonMissing(['MaCTOrder' => $line]);
        $this->signIn($w, $b);
        $this->postJson("/api/orders/$o/send")->assertOk();
        $this->postJson("/api/orders/$o/send")->assertOk();
        $this->signIn($cook, $b);
        $this->getJson("/api/bep-bar/orders?MaCS=$b&board=1")->assertOk()->assertJsonPath('departments.Bep', 2)->assertJsonFragment(['MaCTOrder' => $line]);
        $nl = DB::table('NGUYEN_LIEU')->insertGetId(['TenNL' => 'Bột', 'DonViTinh' => 'kg']);
        DB::table('DINH_MUC')->insert(['MaNL' => $nl, 'MaMon' => $m, 'DinhLuong' => 1, 'DonViTinh' => 'kg']);
        $px = $this->postJson('/api/bep-bar/issue-requests', ['MaCTOrder' => $line, 'items' => [['MaNL' => $nl, 'SoLuongXuat' => 2]]])->assertCreated()->json('MaPX');
        $this->patchJson("/api/bep-bar/items/$line/status", ['MaCS' => $b, 'TrangThaiMon' => 'Da nhan'])->assertUnprocessable();
        $this->signIn($w, $b);
        $this->getJson("/api/service-notifications?MaCS=$b")->assertOk()->assertJsonPath('0.MaTB', -$px);
        $this->putJson("/api/service-notifications/-$px/read", ['MaCS' => $b])->assertOk();
        $stock = $this->identity($b, ['UC4.3'], 'Kho');
        $this->signIn($stock, $b);
        $this->postJson("/api/inventory/issues/$px/confirm")->assertUnprocessable();
        $supplier = DB::table('NHA_CUNG_CAP')->insertGetId(['TenNCC' => 'NCC'], 'MaNCC');
        $receipt = DB::table('PHIEU_NHAP_KHO')->insertGetId([
            'MaNV' => $stock['employee'], 'MaNCC' => $supplier, 'MaCS' => $b, 'TrangThai' => 'Da xac nhan',
        ], 'MaPN');
        DB::table('CT_PHIEU_NHAP')->insert([
            'MaPN' => $receipt, 'MaNL' => $nl, 'SoLuongNhap' => 5, 'SoLuongCon' => 5, 'DonGia' => 100,
        ]);
        $this->postJson("/api/inventory/issues/$px/confirm")->assertCreated();
        $this->signIn($cook, $b);
        foreach (['Da nhan', 'Dang che bien', 'Hoan tat'] as $st) $this->patchJson("/api/bep-bar/items/$line/status", ['MaCS' => $b, 'BoPhan' => 'Bep', 'TrangThaiMon' => $st])->assertOk();
        $this->assertDatabaseHas('PHIEU_XUAT_KHO', ['MaPX' => $px, 'TrangThai' => 'Da xuat']);
        $this->signIn($w, $b);
        $this->getJson("/api/service-notifications?MaCS=$b")->assertOk()
            ->assertJsonPath('0.MaTB', $line)->assertJsonPath('0.DaDoc', false);
    }

    public function test_revenue_history(): void
    {
        $a = $this->branch();
        $b = $this->branch();
        $u = $this->identity($a, [], 'Quan tri he thong');
        $this->signIn($u, $a);
        $t = $this->table($a);
        $o = $this->order($t, $u['employee']);
        $this->orderLine($o, 'Hoan tat');
        $h = $this->postJson('/api/cashier/invoices', ['MaOrders' => [$o], 'MaNV' => $u['employee']])->assertOk()->json('MaHD');
        $this->postJson("/api/cashier/invoices/$h/payments", ['MaNV' => $u['employee'], 'MaYeuCau' => (string)Str::uuid(), 'HinhThuc' => 'Tien mat', 'SoTien' => 10000])->assertCreated();
        $sum = function($cs){$d=now()->toDateString();return $this->getJson("/api/finance/dashboard?MaCS=$cs&from=$d&to=$d")->assertOk()->json('DoanhThuThanhToan');};
        $this->assertEquals(10000, $sum($a));
        $this->assertEquals(0, $sum($b));
        $date = now()->toDateString();
        $this->getJson("/api/finance/dashboard?MaCS=$a&from=$date&to=$date")
            ->assertOk()->assertJsonPath('TheoNgay.0.Ngay', $date);
        $area = DB::table('BAN')->where('MaBan', $t)->value('MaKV');
        $this->putJson("/api/areas/$area", ['MaCS' => $b, 'TenKV' => 'Khu mới', 'TrangThai' => 'Dang hoat dong'])->assertUnprocessable();
        $this->assertEquals(10000, $sum($a));
        $this->assertEquals(0, $sum($b));
    }

    public function test_disabled_area(): void
    {
        $b = $this->branch();
        $s = $this->identity($b, ['UC1.2'], 'Giam sat');
        $this->signIn($s, $b);
        $t = $this->table($b);
        $area = DB::table('BAN')->where('MaBan', $t)->value('MaKV');
        $this->deleteJson("/api/areas/$area")->assertOk();
        $w = $this->identity($b, ['UC2.2']);
        $this->signIn($w, $b);
        $this->postJson('/api/orders', ['MaBan' => $t, 'MaNV' => $w['employee']])->assertUnprocessable();
    }

    public function test_current_reservation(): void
    {
        $b = $this->branch(); $u=$this->identity($b, ['UC1.1', 'UC2.2']);
        $this->signIn($u, $b);
        $t = $this->table($b);
        $id = $this->postJson('/api/reservations', ['HoTen' => 'Test', 'SDT' => '0900000000', 'MaCS' => $b, 'MaBan' => [$t], 'MaNV' => $u['employee'], 'SoNguoi' => 2, 'ThoiGianDen' => now()->addMinutes(5)->toDateTimeString(), 'ThoiGianKetThucDuKien' => now()->addMinutes(125)->toDateTimeString()])->assertCreated()->json('MaDatBan');
        $this->putJson("/api/reservations/$id/status", ['TrangThai' => 'Da xac nhan'])->assertOk();
        $this->getJson("/api/tables?MaCS=$b")->assertOk()->assertJsonPath('0.TrangThai', 'Trong');
        $this->travel(10)->minutes();
        $this->getJson("/api/tables?MaCS=$b")->assertOk()->assertJsonPath('0.TrangThai', 'Dang giu cho');
        $this->postJson('/api/orders', ['MaBan' => $t, 'MaNV' => $u['employee']])->assertUnprocessable();
        $this->travel(130)->minutes();
        $this->getJson("/api/tables?MaCS=$b")->assertOk()->assertJsonPath('0.TrangThai', 'Trong');
        $this->travelBack();
    }

    public function test_branch_stop_preserves_other_branch(): void
    {
        $a = $this->branch();
        $b = $this->branch();
        $u = $this->identity($a, [], 'Quan tri he thong');
        $this->signIn($u, $a);
        $this->orderLine($this->order($this->table($a), $u['employee']));
        $m = DB::table('MON')->value('MaMon');
        foreach ([$a, $b] as $cs) DB::table('GIA_MON_CO_SO')->insert(['MaMon' => $m, 'MaCS' => $cs, 'DonGia' => 50000, 'TrangThaiBan' => 'Dang ban']);
        $this->getJson("/api/menu-items?MaCS=$b")->assertOk()->assertJsonPath('0.CoTheBan', true);
        $this->putJson("/api/menu-items/$m/branch-status", ['MaCS' => $a, 'TrangThaiBan' => 'Ngung ban'])->assertSuccessful();
        $this->getJson("/api/menu-items?MaCS=$a&TrangThai=Ngung%20ban")->assertOk()->assertJsonPath('0.CoTheBan', false);
        $this->getJson("/api/menu-items?MaCS=$b")->assertOk()->assertJsonPath('0.CoTheBan', true);
    }

    public function test_payment_closes_booking_only_after_last_table_is_settled(): void
    {
        $branch = $this->branch();
        $admin = $this->identity($branch, [], 'Quan tri he thong');
        $this->signIn($admin, $branch);
        $actor = ['MaNV' => $admin['employee']];
        $tables = [$this->table($branch), $this->table($branch)];
        $id = $this->postJson('/api/reservations', $actor + [
            'MaCS' => $branch, 'MaBan' => $tables, 'HoTen' => 'Lan', 'SDT' => '0900000000',
            'SoNguoi' => 2, 'ThoiGianDen' => now()->addMinute()->toDateTimeString(),
            'ThoiGianKetThucDuKien' => now()->addHours(2)->toDateTimeString(),
        ])->assertCreated()->json('MaDatBan');
        $this->travel(2)->minutes();
        foreach (['Da xac nhan', 'Khach da den'] as $state) {
            $this->putJson("/api/reservations/$id/status", ['TrangThai' => $state])->assertOk();
        }
        $orders = [];
        foreach ($tables as $table) {
            $order = $this->postJson('/api/orders', $actor + ['MaBan' => $table])->assertCreated()->json('MaOrder');
            $this->assertDatabaseHas('PHIEU_ORDER', ['MaOrder' => $order, 'MaCSLap' => $branch, 'MaDatBan' => $id]);
            $this->orderLine($order, 'Hoan tat');
            DB::table('PHIEU_ORDER')->where('MaOrder', $order)->update(['TrangThai' => 'Da gui']);
            $orders[] = $order;
        }
        foreach ($orders as $index => $order) {
            $invoice = $this->postJson('/api/cashier/invoices', $actor + ['MaOrders' => [$order]])->assertOk()->json('MaHD');
            $this->postJson("/api/cashier/invoices/$invoice/payments", $actor + [
                'MaYeuCau' => (string) Str::uuid(), 'HinhThuc' => 'Tien mat', 'SoTien' => 10000,
            ])->assertCreated();
            $this->assertDatabaseHas('DAT_BAN', [
                'MaDatBan' => $id, 'TrangThai' => $index === 0 ? 'Khach da den' : 'Hoan tat',
            ]);
        }
        $this->assertSame(2, DB::table('BAN')->whereIn('MaBan', $tables)->where('TrangThai', 'Trong')->count());
        $this->travelBack();
    }
    private function sale($status = 'Hoan tat', $shift = false, $quantity = 1)
    {
        $b = $this->branch();
        $u = $this->identity($b, [], 'Quan tri he thong');
        $this->signIn($u, $b);
        $t = $this->table($b);
        $o = $this->order($t, $u['employee']);
        $l = $this->orderLine($o, $status);
        DB::table('CHI_TIET_ORDER')->where('MaCTOrder', $l)->update(['SoLuong' => $quantity]);
        $a = ['MaNV' => $u['employee']];
        if ($shift) {
            $a['MaCa'] = DB::table('CA_LAM')->insertGetId([
                'MaCS' => $b, 'TenCa' => 'Audit', 'GioVao' => '00:00', 'GioRa' => '23:59:59',
            ], 'MaCa');
        }
        $h = $this->postJson('/api/cashier/invoices', $a+['MaOrders' => [$o]])->assertOk()->json('MaHD');
        return [$b, $t, $o, $l, $a, $h];
    }

    private function cash($h, $a, $value)
    {
        $this->postJson("/api/cashier/invoices/$h/payments", $a+['SoTien' => $value, 'HinhThuc' => 'Tien mat', 'MaYeuCau' => (string)Str::uuid()])->assertCreated();
    }

    public function test_pay_during_cooking()
    {
        $b = $this->branch();
        $u = $this->identity($b, [], 'Quan tri he thong');
        $this->signIn($u, $b);
        $o = $this->order($this->table($b), $u['employee']);
        $l = $this->orderLine($o, 'Dang che bien');
        $this->postJson('/api/cashier/invoices', ['MaOrders' => [$o], 'MaNV' => $u['employee']])->assertUnprocessable();
        $this->getJson("/api/bep-bar/orders?MaCS=$b")->assertJsonFragment(['MaCTOrder' => $l]);
        $this->patchJson("/api/bep-bar/items/$l/status", ['MaCS' => $b, 'TrangThaiMon' => 'Hoan tat'])->assertOk();
    }

    public function test_discount_after_partial()
    {
        [$b, $t, $o, $l, $a, $h] = $this->sale();
        $this->cash($h, $a, 8000);
        $id = DB::table('KHUYEN_MAI')->insertGetId(['TenKM' => 'Test', 'HinhThuc' => 'So tien', 'GiaTri' => 5000, 'NganSach' => 100000, 'NgayBD' => now()->subDay(), 'NgayKT' => now()->addDay(), 'TrangThai' => 'Dang ap dung', 'MaNV' => $a['MaNV']], 'MaKM');
        $this->postJson("/api/cashier/invoices/$h/promotions", ['MaKM' => $id])->assertUnprocessable();
        $this->assertDatabaseHas('HOA_DON', ['MaHD' => $h, 'GiamGia' => 0, 'TongTien' => 10000, 'TrangThai' => 'Dang mo']);
        $this->assertEquals(8000, DB::table('THANH_TOAN')->where('MaHD', $h)->sum('SoTien'));
    }

    public function test_discount_during_pending_payment()
    {
        [$b, $t, $o, $l, $a, $h] = $this->sale();
        $this->postJson("/api/cashier/invoices/$h/payments", $a+['SoTien' => 8000, 'HinhThuc' => 'QR', 'MaYeuCau' => (string)Str::uuid()])->assertCreated();
        $id = DB::table('KHUYEN_MAI')->insertGetId(['TenKM' => 'Test', 'HinhThuc' => 'So tien', 'GiaTri' => 5000, 'NganSach' => 100000, 'NgayBD' => now()->subDay(), 'NgayKT' => now()->addDay(), 'TrangThai' => 'Dang ap dung', 'MaNV' => $a['MaNV']], 'MaKM');
        $this->postJson("/api/cashier/invoices/$h/promotions", ['MaKM' => $id])->assertUnprocessable();
        $this->assertDatabaseHas('HOA_DON', ['MaHD' => $h, 'GiamGia' => 0, 'TongTien' => 10000, 'TrangThai' => 'Dang mo']);
        $this->assertEquals(8000, DB::table('THANH_TOAN')->where('MaHD', $h)->sum('SoTien'));
    }

    public function test_stale_handover()
    {
        [$b, $t, $o, $l, $a, $h] = $this->sale('Hoan tat', true);
        $params = ['MaCS' => $b, 'MaCa' => $a['MaCa'], 'NgayCa' => now()->toDateString()];
        $id = $this->postJson('/api/cashier/shift-reports', $params+['MaNVBanGiao' => $a['MaNV'], 'TienMatThucTe' => 0, 'TienMatDuKien' => 0])->assertCreated()->json('BaoCao.MaBC');
        $this->cash($h, $a, 10000);
        $this->getJson('/api/cashier/shift-summary?'.http_build_query($params))->assertOk()->assertJsonFragment(['TienMatHeThong' => 10000]);
        $this->postJson("/api/cashier/shift-reports/$id/confirm", $a)->assertConflict();
        $this->postJson('/api/cashier/shift-reports', $params+['MaNVBanGiao' => $a['MaNV'], 'TienMatThucTe' => 10000, 'TienMatDuKien' => 10000, 'KiemLai' => $id])->assertCreated();
        $this->postJson("/api/cashier/shift-reports/$id/confirm", $a)->assertOk();
        $this->assertDatabaseHas('BAO_CAO_CUOI_CA', ['MaBC' => $id, 'ChenhLech' => 0, 'TienMat' => 10000, 'TrangThai' => 'Da doi soat']);
        $date = now()->toDateString();
        $this->getJson("/api/finance/reconciliation?MaCS=$b&from=$date&to=$date")->assertOk()->assertJsonPath('data.0.LechPOS', 0)->assertJsonPath('data.0.LechSo', 0);
    }

    public function test_late_receipt_belongs_to_one_overnight_shift(): void
    {
        [$b, $t, $o, $l, $a, $h] = $this->sale('Hoan tat', true);
        DB::table('CA_LAM')->where('MaCa', $a['MaCa'])->update(['GioVao'=>'22:00', 'GioRa'=>'03:00']);
        $this->cash($h, $a, 10000);
        DB::table('THANH_TOAN')->where('MaHD', $h)->update(['ThoiGian'=>'2026-11-15 03:05:00']);
        $url = '/api/cashier/shift-summary?'.http_build_query(['MaCS'=>$b, 'MaCa'=>$a['MaCa']]);
        $this->getJson($url.'&NgayCa=2026-11-14')->assertOk()->assertJsonPath('TienMatHeThong', 10000);
        $this->getJson($url.'&NgayCa=2026-11-15')->assertOk()->assertJsonPath('TienMatHeThong', 0);
    }

    public function test_cancel_last()
    {
        $b = $this->branch();
        $u = $this->identity($b, ['UC2.3', 'UC2.2']);
        $this->signIn($u, $b);
        $t = $this->table($b);
        $o = $this->order($t, $u['employee']);
        $l = $this->orderLine($o);
        $this->deleteJson("/api/orders/$o/items/$l", ['PhienBan' => 1, 'LyDo' => 'Khách về'])->assertOk();
        $this->postJson("/api/orders/$o/cancel", ['LyDo' => 'Hết món'])->assertOk();
        $this->getJson("/api/tables?MaCS=$b")->assertJsonPath('0.TrangThai', 'Trong');
        $this->assertDatabaseHas('PHIEU_ORDER', ['MaOrder' => $o, 'TrangThai' => 'Da huy']);
    }

    public function test_cancel_finished()
    {
        $b = $this->branch();
        $u = $this->identity($b, ['UC2.3']);
        $this->signIn($u, $b);
        $o = $this->order($this->table($b), $u['employee']);
        $l = $this->orderLine($o, 'Hoan tat');
        $s = $this->identity($b, ['UC2.3'], 'Giam sat');
        $this->deleteJson("/api/orders/$o/items/$l", ['PhienBan' => 1, 'LyDo' => 'Khách trả món', 'MaNVDuyet' => $s['employee'], 'MatKhauNVDuyet' => $s['password']])->assertOk();
    }

    public function test_expired_booking()
    {
        $b = $this->branch();
        $u = $this->identity($b, ['UC1.1']);
        $this->signIn($u, $b);
        $t = $this->table($b);
        $id = $this->postJson('/api/reservations', ['HoTen' => 'An', 'SDT' => '0900000000', 'MaCS' => $b, 'MaBan' => [$t], 'MaNV' => $u['employee'], 'SoNguoi' => 2, 'ThoiGianDen' => now()->addMinute()->toDateTimeString(), 'ThoiGianKetThucDuKien' => now()->addHour()->toDateTimeString()])->assertCreated()->json('MaDatBan');
        $this->travel(125)->minutes();
        $this->putJson("/api/reservations/$id/status", ['TrangThai' => 'Da xac nhan'])->assertUnprocessable();
        $this->putJson("/api/reservations/$id/status", ['TrangThai' => 'Khach da den'])->assertUnprocessable();
        $this->travelBack();
    }

    public function test_complaint_history()
    {
        $b = $this->branch();
        $u = $this->identity($b, ['UC2.5']);
        $this->signIn($u, $b);
        $t = $this->table($b);
        $table = DB::table('BAN')->where('MaBan', $t)->first();
        $id = $this->postJson('/api/complaints', ['MaBan' => $t, 'MoTa' => 'Phản ánh về bàn'])->assertCreated()->json('data.MaKN');
        $this->getJson('/api/complaints')->assertJsonPath('data.data.0.SoBan', $table->SoBan);
        $s = $this->identity($b, ['UC2.5', 'UC1.2'], 'Giam sat');
        $this->signIn($s, $b);
        $this->putJson("/api/tables/$t", ['MaKV' => $table->MaKV, 'SoBan' => 'New-99', 'SoCho' => 10, 'TrangThai' => 'Trong'])->assertOk();
        $this->getJson('/api/complaints')->assertJsonPath('data.data.0.MaKN', $id)->assertJsonPath('data.data.0.SoBan', $table->SoBan);
    }

    public function test_payroll_draft()
    {
        $b = $this->branch();
        $u = $this->identity($b, ['UC6.4'], 'Nhan su');
        $this->signIn($u, $b);
        $m = now()->startOfMonth()->toDateString();
        $e = $u['employee'];
        DB::table('HOP_DONG')->insert(['MaNV' => $e, 'NgayBD' => $m, 'LoaiHD' => 'Test', 'LuongCoBan' => 100]);
        $shift = DB::table('CA_LAM')->insertGetId(['TenCa' => 'Sáng', 'MaCS' => $b, 'GioVao' => '08:00', 'GioRa' => '12:00'], 'MaCa');
        DB::table('CHAM_CONG')->insert(['MaNV' => $e, 'MaCS' => $b, 'MaCa' => $shift, 'Ngay' => $m, 'GioVao' => "$m 08:00", 'GioRa' => "$m 12:00"]);
        $url = '/api/hr/payrolls/generate';
        $body = ['MaCS' => $b, 'KyLuong' => $m];
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('SoLuongTaoMoi', 1);
        DB::table('HOP_DONG')->where('MaNV', $e)->update(['LuongCoBan' => 200]);
        $this->postJson($url, $body)->assertCreated()->assertJsonPath('SoLuongCapNhat', 1);
        $this->assertDatabaseHas('BANG_LUONG', ['MaNV' => $e, 'TrangThai' => 'Nhap', 'LuongCoBan' => 200]);
    }

    public function test_catalog_and_department()
    {
        $b = $this->branch();
        $u = $this->identity($b, [], 'Quan tri he thong');
        $this->signIn($u, $b);
        $t = $this->table($b);
        $o = $this->order($t, $u['employee']);
        $l = $this->orderLine($o);
        $m = DB::table('CHI_TIET_ORDER')->where('MaCTOrder', $l)->value('MaMon');
        $d = DB::table('MON')->where('MaMon', $m)->value('MaDM');
        DB::table('GIA_MON_CO_SO')->insert(['MaMon' => $m, 'MaCS' => $b, 'DonGia' => 10000, 'TrangThaiBan' => 'Dang ban']);
        $body = ['TenDM' => 'Test', 'NoiCheBien' => 'Bar', 'TrangThai' => 'Ngung hoat dong'];
        $this->putJson("/api/categories/$d", $body)->assertOk();
        $this->getJson("/api/menu-items?MaCS=$b")->assertJsonPath('0.CoTheBan', false);
        $request = ['MaMon' => $m, 'SoLuong' => 1, 'MaYeuCau' => Str::random(15)];
        $this->postJson("/api/orders/$o/items", $request)->assertUnprocessable();
        $body['TrangThai'] = 'Dang hoat dong';
        $this->putJson("/api/categories/$d", $body)->assertOk();
        $next = $this->postJson("/api/orders/$o/items", $request)->assertCreated()->json('MaCTOrder');
        $this->postJson("/api/orders/$o/send")->assertOk();
        $this->getJson("/api/bep-bar/orders?MaCS=$b&BoPhan=Bep")->assertJsonCount(1, 'data')->assertJsonPath('data.0.MaCTOrder', $l);
        $this->getJson("/api/bep-bar/orders?MaCS=$b&BoPhan=Bar")->assertJsonCount(1, 'data')->assertJsonPath('data.0.MaCTOrder', $next);
    }

    public function test_stale_order_quantity()
    {
        $b = $this->branch();
        $u = $this->identity($b, ['UC2.3']);
        $this->signIn($u, $b);
        $t = $this->table($b);
        $o = $this->order($t, $u['employee']);
        $l = $this->orderLine($o);
        $url = "/api/orders/$o/items/$l";
        $this->putJson($url, ['PhienBan' => 1, 'LyDo' => 'Sửa', 'SoLuong' => 2, 'GhiChu' => 'không cay'])->assertOk();
        $this->putJson($url, ['PhienBan' => 1, 'LyDo' => 'Sửa', 'SoLuong' => 2, 'GhiChu' => null])->assertConflict();
        $this->assertDatabaseHas('CHI_TIET_ORDER', ['MaCTOrder' => $l, 'SoLuong' => 2, 'GhiChu' => 'không cay']);
    }

    public function test_split_then_merge_preserves_total_and_quantity(): void
    {
        [$b, $t, $o, $l, $a, $h] = $this->sale(quantity: 3);
        $detail = DB::table('CT_HOA_DON')->where('MaHD', $h)->value('MaCTHD');
        $url = "/api/cashier/invoices/$h";
        $split = $this->postJson("$url/split", $a + [
            'items' => [['MaCTHD' => $detail, 'SoLuongTach' => 1]],
        ])->assertOk()->json('MaHD');
        $this->assertDatabaseHas('HOA_DON', ['MaHD' => $split, 'TongTien' => 10000]);
        $this->assertDatabaseHas('HOA_DON', ['MaHD' => $h, 'TongTien' => 20000]);
        $this->postJson("$url/merge", $a + ['MaHDNguon' => [$split]])->assertOk();
        $this->assertDatabaseHas('CT_HOA_DON', ['MaHD' => $h, 'MaCTOrder' => $l, 'SoLuong' => 3]);
        $this->assertDatabaseHas('HOA_DON', ['MaHD' => $h, 'TongTien' => 30000]);
    }

    public function test_split_everything()
    {
        [$b, $t, $o, $l, $a, $h] = $this->sale();
        $d = DB::table('CT_HOA_DON')->where('MaHD', $h)->value('MaCTHD');
        $this->postJson("/api/cashier/invoices/$h/split", $a+['items' => [['MaCTHD' => $d, 'SoLuongTach' => 1]]])->assertUnprocessable();
        $this->assertDatabaseHas('CT_HOA_DON', ['MaHD' => $h, 'SoLuong' => 1]);
        $this->assertDatabaseHas('HOA_DON', ['MaHD' => $h, 'TrangThai' => 'Dang mo', 'TongTien' => 10000]);
    }

    public function test_expired_lot_warning()
    {
        $b = $this->branch();
        $u = $this->identity($b, ['UC4.1', 'UC4.3'], 'Kho');
        $this->signIn($u, $b);
        $s = DB::table('NHA_CUNG_CAP')->insertGetId(['TenNCC' => 'Supplier'], 'MaNCC');
        $i = DB::table('NGUYEN_LIEU')->insertGetId(['TenNL' => 'Test', 'DonViTinh' => 'kg', 'TonToiThieu' => 2], 'MaNL');
        $pn = DB::table('PHIEU_NHAP_KHO')->insertGetId(['MaNV' => $u['employee'], 'MaNCC' => $s, 'MaCS' => $b, 'NgayNhap' => now()->subWeek(), 'TrangThai' => 'Da xac nhan'], 'MaPN');
        DB::table('CT_PHIEU_NHAP')->insert(['MaPN' => $pn, 'MaNL' => $i, 'SoLuongNhap' => 5, 'SoLuongCon' => 5, 'DonGia' => 100, 'HanSuDung' => now()->subDay()]);
        $this->getJson("/api/inventory/dashboard?MaCS=$b")->assertOk()->assertJsonPath('SoNguyenLieuCanNhap', 1);
        $this->postJson('/api/inventory/issues', ['MaCS' => $b, 'MaNV' => $u['employee'], 'BoPhanNhan' => 'Bep', 'items' => [['MaNL' => $i, 'SoLuongXuat' => 1]]])->assertUnprocessable();
        $cook = $this->identity($b, ['UC4.5'], 'Bep');
        $this->signIn($cook, $b);
        $line = $this->orderLine($this->order($this->table($b), $cook['employee']));
        $menu = DB::table('CHI_TIET_ORDER')->where('MaCTOrder', $line)->value('MaMon');
        DB::table('DINH_MUC')->insert(['MaMon' => $menu, 'MaNL' => $i, 'DinhLuong' => 250, 'DonViTinh' => 'g']);
        $url = "/api/inventory/recipes?MaCS=$b&MaMon=$menu";
        $this->getJson($url)->assertOk()->assertJsonPath('0.GiaVon', null);
        DB::table('CT_PHIEU_NHAP')->insert(['MaPN' => $pn, 'MaNL' => $i, 'SoLuongNhap' => 1, 'SoLuongCon' => 1, 'DonGia' => 200, 'HanSuDung' => now()->addDay()]);
        $this->getJson($url)->assertOk()->assertJsonPath('0.GiaVon', 50);
    }

    public function test_unpaid_promotion_report()
    {
        [$b, $t, $o, $l, $a, $h] = $this->sale();
        $id = DB::table('KHUYEN_MAI')->insertGetId(['TenKM' => 'Test', 'HinhThuc' => 'So tien', 'GiaTri' => 5000, 'NganSach' => 100000, 'NgayBD' => now()->subDay(), 'NgayKT' => now()->addDay(), 'TrangThai' => 'Dang ap dung', 'MaNV' => $a['MaNV']], 'MaKM');
        DB::table('KHUYEN_MAI')->where('MaKM', $id)->update(['DonToiThieu' => 11000]);
        $this->postJson("/api/cashier/invoices/$h/promotions", ['MaKM' => $id])->assertUnprocessable();
        DB::table('KHUYEN_MAI')->where('MaKM', $id)->update(['DonToiThieu' => 10000]);
        $this->postJson("/api/cashier/invoices/$h/promotions", ['MaKM' => $id])->assertOk();
        $this->assertDatabaseHas('HOA_DON', ['MaHD' => $h, 'TrangThai' => 'Dang mo']);
        $this->getJson("/api/finance/promotion-performance?MaCS=$b")->assertOk()->assertJsonPath('data.0.SoHoaDon', 0);
        $this->cash($h, $a, 5000);
        $result = $this->getJson("/api/finance/promotion-performance?MaCS=$b")->assertOk()->assertJsonPath('data.0.SoHoaDon', 1);
        $this->assertEquals(5000, $result->json('data.0.ChenhDoanhThu'));
    }

    public function test_pos_request_is_idempotent_scoped_and_consumed_by_invoice(): void
    {
        $branch = $this->branch();
        $staff = $this->identity($branch, ['UC5.1']);
        $this->signIn($staff, $branch);
        $order = $this->order($this->table($branch), $staff['employee']);
        $line = $this->orderLine($order);
        $url = "/api/orders/$order/request-payment";
        $this->postJson($url)->assertUnprocessable();
        DB::table('CHI_TIET_ORDER')->where('MaCTOrder', $line)->update(['TrangThaiMon'=>'Hoan tat']);
        $this->postJson($url)->assertOk();
        $stamp = DB::table('PHIEU_ORDER')->where('MaOrder', $order)->value('YeuCauThanhToanLuc');
        $this->assertNotNull($stamp);
        $this->travel(3)->seconds();
        $this->postJson($url)->assertOk();
        $this->assertDatabaseHas('PHIEU_ORDER', ['MaOrder'=>$order, 'YeuCauThanhToanLuc'=>$stamp,'NguoiYeuCau'=>$staff['employee']]);
        $this->postJson('/api/cashier/invoices', [])->assertForbidden();
        $other = $this->branch();
        $this->signIn($this->identity($other, ['UC5.1']), $other);
        $this->postJson($url)->assertForbidden();
        $this->getJson("/api/cashier/orders/$order")->assertForbidden();
        $cashier = $this->identity($branch, ['UC5.1','UC5.2','UC5.4'], 'Thu ngan');
        $this->signIn($cashier, $branch);
        $this->getJson("/api/cashier/orders?MaCS=$branch")->assertOk()->assertJsonPath('data.0.MaOrder', $order);
        $this->postJson('/api/cashier/invoices', ['MaOrders'=>[$order],'MaNV'=>$cashier['employee']])->assertOk();
        $this->assertDatabaseHas('PHIEU_ORDER', ['MaOrder'=>$order, 'YeuCauThanhToanLuc'=>null]);
        $this->postJson($url)->assertUnprocessable();
    }

    public function test_supervisor_shift_lookup_without_payroll_or_cash_collection(): void
    {
        $branch = $this->branch();
        $this->signIn($this->identity($branch, ['UC5.6','UC6.3'], 'Giam sat'), $branch);
        foreach (['hr/shifts','hr/attendance','cashier/shifts','cashier/shift-reports'] as $path) {
            $this->getJson("/api/$path?MaCS=$branch")->assertOk();
        }
        $this->getJson("/api/hr/payrolls?MaCS=$branch")->assertForbidden();
        $this->postJson('/api/hr/shifts', [])->assertForbidden();
        $this->postJson('/api/cashier/invoices/1/payments', [])->assertForbidden();
    }

    private function deliveryFixture(): array
    {
        $branch = $this->branch();
        $worker = $this->identity($branch, ['UC4.2'], 'Kho');
        $buyer = $this->identity($branch, ['UC4.7'], 'Mua hang');
        $this->signIn($worker, $branch);
        $supplier = DB::table('NHA_CUNG_CAP')->insertGetId([
            'TenNCC'=>'NCC '.Str::random(8), 'Email'=>Str::random(8).'@example.org','TrangThai'=>'Dang hop tac',
        ], 'MaNCC');
        $ingredient = DB::table('NGUYEN_LIEU')->insertGetId([
            'TenNL'=>Str::random(8),'DonViTinh'=>'kg','TonToiThieu'=>0,'TrangThai'=>'Dang su dung',
        ], 'MaNL');
        $header = ['MaNCC'=>$supplier, 'MaCS'=>$branch];
        $po = DB::table('DON_DAT_HANG')->insertGetId($header + ['MaNV'=>$buyer['employee'],'TrangThai'=>'Da duyet'], 'MaPO');
        DB::table('CT_DON_DAT_HANG')->insert(['MaPO'=>$po,'MaNL'=>$ingredient,'SoLuong'=>10,'DonGia'=>100]);
        $body = $header + ['MaNV'=>$worker['employee'],'MaPO'=>$po,'items'=>[
            ['MaNL'=>$ingredient,'SoLuongNhap'=>13,'DonGia'=>100,'DatChatLuong'=>true],
        ]];
        return [$branch,$worker,$buyer,$body];
    }

    public function test_delivery_approval_and_refusal_only_change_stock_on_confirmation(): void
    {
        foreach ([true,false] as $accept) {
            [$branch,$worker,$buyer,$body] = $this->deliveryFixture();
            $id = $this->postJson('/api/inventory/receipts', $body)->assertCreated()->json('MaPN');
            $base = "/api/inventory/receipts/$id";
            $this->postJson("$base/confirm")->assertUnprocessable();
            $line = DB::table('CT_PHIEU_NHAP')->where('MaPN',$id)->first();
            $decision = ['MaCTPN'=>$line->MaCTPN,'Duyet'=>$accept,'LyDo'=>'Đối chiếu chứng từ'];
            $this->postJson("$base/review",$decision)->assertForbidden();
            $this->signIn($buyer, $branch);
            $this->getJson("/api/inventory/receipts?MaCS=$branch")->assertOk()->assertJsonPath('0.items.0.XuLyVuot','Cho duyet');
            $this->postJson("$base/review",$decision)->assertOk();
            $this->postJson("$base/review",$decision)->assertConflict();
            $this->assertDatabaseHas('CT_PHIEU_NHAP',['MaPN'=>$id,'SoLuongCon'=>0,'NguoiXuLy'=>$buyer['employee']]);
            $this->signIn($worker,$branch);
            $this->postJson("$base/confirm")->assertOk();
            $this->postJson("$base/confirm")->assertUnprocessable();
            $this->assertDatabaseHas('CT_PHIEU_NHAP',['MaPN'=>$id,'SoLuongCon'=>$accept ? 13 : 10]);
            $this->assertDatabaseHas('DON_DAT_HANG',['MaPO'=>$body['MaPO'],'TrangThai'=>'Da nhan du']);
        }
    }

    public function test_refused_and_expired_lines_are_recorded_without_lots(): void
    {
        [$branch,,,$body] = $this->deliveryFixture();
        $body['items'][0]['DatChatLuong'] = false;
        $this->postJson('/api/inventory/receipts',$body)->assertUnprocessable();
        $body['items'][0]['LyDoLoai'] = 'Hỏng';
        foreach (['Hỏng','Quá hạn'] as $reason) {
            $id = $this->postJson('/api/inventory/receipts',$body)->assertCreated()->json('MaPN');
            $this->assertDatabaseMissing('CT_PHIEU_NHAP',['MaPN'=>$id]);
            $this->assertDatabaseHas('PHIEU_NHAP_KHO',['MaPN'=>$id,'TrangThai'=>'Da huy']);
            $this->assertStringContainsString($reason,$this->getJson("/api/inventory/receipts?MaCS=$branch")->assertOk()->json('0.HangLoai.0.LyDoLoai'));
            $body['items'][0]['DatChatLuong'] = true;
            $body['items'][0]['HanSuDung'] = today()->subDay()->toDateString();
        }
    }

    public function test_purchase_mail_requires_transport_and_cannot_repeat(): void
    {
        [$branch,,$buyer,$body] = $this->deliveryFixture();
        $po = $body['MaPO'];
        $url = "/api/inventory/purchase-orders/$po/send";
        $this->signIn($buyer,$branch);
        config(['mail.default'=>'log']);
        $this->postJson($url)->assertUnprocessable();
        $this->assertDatabaseHas('DON_DAT_HANG',['MaPO'=>$po,'TrangThai'=>'Da duyet']);
        config(['mail.default'=>'array']);
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertUnprocessable();
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1,$messages);
        $this->assertStringContainsString("Đơn mua hàng #$po",$messages->first()->getOriginalMessage()->getTextBody());
        $this->assertDatabaseHas('DON_DAT_HANG',['MaPO'=>$po,'TrangThai'=>'Da gui']);
    }

    public function test_partial_delivery_next_date_and_branch_stock_totals(): void
    {
        [$branch,$worker,$buyer,$body] = $this->deliveryFixture();
        $body['items'][0]['SoLuongNhap'] = 4;
        $po = $body['MaPO'];
        $submit = function () use ($body) {
            $id = $this->postJson('/api/inventory/receipts',$body)->assertCreated()->json('MaPN');
            $this->postJson("/api/inventory/receipts/$id/confirm")->assertOk();
        };
        $submit();
        $this->assertDatabaseHas('DON_DAT_HANG',['MaPO'=>$po,'TrangThai'=>'Da nhan mot phan']);
        $this->signIn($buyer,$branch);
        $date = today()->addDay()->toDateString();
        $this->patchJson("/api/inventory/purchase-orders/$po/delivery", ['NgayGiaoTiep'=>$date])->assertOk();
        $this->assertDatabaseHas('DON_DAT_HANG',['MaPO'=>$po,'NgayGiaoTiep'=>$date]);
        $this->signIn($worker,$branch);
        $submit();
        $this->signIn($this->identity($branch,['UC7.5'],'Ke toan'),$branch);
        $day = now()->toDateString();
        $this->getJson("/api/finance/dashboard?MaCS=$branch&from=$day&to=$day")->assertOk()
            ->assertJsonPath('GiaTriTonHienTai',800)->assertJsonPath('GiaTriNhap',800)
            ->assertJsonPath('GiaTriXuat',0)->assertJsonPath('ChenhLechThuChi',0);
    }

    public function test_report_permission_catalog_accepts_39_codes_only(): void
    {
        $branch = $this->branch();
        $this->signIn($this->identity($branch,['UC8.3'],'IT'),$branch);
        $role = $this->identity($branch, ['UC2.2'])['user']->MaVaiTro;
        $codes = [];
        foreach ([3,5,3,7,6,4,6,5] as $group => $size) {
            for ($i = 1; $i <= $size; $i++) $codes[] = 'UC'.($group+1).'.'.$i;
        }
        $url = "/api/system/roles/$role/permissions";
        $this->putJson($url,['Quyen'=>$codes])->assertOk();
        $this->putJson($url,['Quyen'=>['UC5.7']])->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertExactJson($codes);
    }
}
