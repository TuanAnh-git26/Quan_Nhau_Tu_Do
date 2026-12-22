<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class Nhom8DemoSeeder extends Seeder
{
    private const MARKER = 'Nhom8DemoV1';

    // Danh mục, món, giá, nguyên liệu chính, nhà cung cấp.
    private const GUEST_NOTE = 'Khách mẫu M08';
    private const GUESTS = ['Minh Châu', 'Anh Khoa', 'Hải Đăng', 'Nhật Minh', 'Tuệ Lâm', 'Bảo Anh', 'Thành Đạt',
        'Ngọc Anh', 'Hà My', 'Quang Huy', 'Đức Anh', 'Mai Phương', 'Gia Hân'];

    private const MENU = [
        ['Gà bản', 'Gà nướng mắc khén', 219000, 'Gà ta', 'Nông trại Đồi Xanh'],
        ['Bò chảo', 'Bò sốt tiêu xanh', 159000, 'Thăn bò', 'Thực phẩm Đồng Cỏ'],
        ['Món sông', 'Cá lăng om chuối', 189000, 'Cá lăng', 'Thủy sản Sông Đà'],
        ['Rau theo mùa', 'Ngọn su su xào tỏi', 59000, 'Ngọn su su', 'Rau sạch Tam Đảo'],
        ['Món lai rai', 'Tai heo trộn thính', 89000, 'Tai heo', 'Bếp Việt'],
        ['Hải sản hấp', 'Ngao hấp sả', 99000, 'Ngao trắng', 'Hải sản Vịnh Xanh'],
        ['Đậu thủ công', 'Đậu chiên sả ớt', 49000, 'Đậu phụ', 'Đậu làng Mơ'],
        ['Trà trái cây', 'Trà đào cam sả', 39000, 'Đào miếng', 'Vườn Đào'],
        ['Nước ép tươi', 'Ép dứa bạc hà', 45000, 'Dứa mật', 'Trái cây Miền Nắng'],
        ['Soda mát lạnh', 'Soda chanh leo', 42000, 'Chanh leo', 'Cao nguyên Mộc Châu'],
        ['Sinh tố', 'Sinh tố xoài', 49000, 'Xoài cát', 'Vựa quả Miền Tây'],
        ['Nước mát', 'Nước sấu ngâm', 29000, 'Sấu xanh', 'Sấu Hà Thành'],
        ['Trà thảo mộc', 'Trà gừng mật ong', 35000, 'Gừng tươi', 'Gia vị Núi Đá'],
    ];

    private const STAFF = [
        ['Nguyễn Minh An', 'Thu ngan', 'Thu ngân'],
        ['Lê Thanh Mai', 'Phuc vu', 'Phục vụ bàn'],
        ['Trần Hoàng Nam', 'Giam sat', 'Giám sát ca'],
        ['Hồ Ngọc Linh', 'Kho', 'Thủ kho'],
        ['Đỗ Hồng Sơn', 'Mua hang', 'Thu mua'],
        ['Vũ Thu Hà', 'Ke toan', 'Kế toán'],
        ['Phạm Đức Huy', 'IT', 'Kỹ thuật'],
        ['Bùi Hải Yến', 'Marketing', 'Truyền thông'],
        ['Đặng Anh Tú', 'Ban giam doc', 'Giám đốc'],
        ['Lý Thảo Vy', 'Nhan su', 'Nhân sự'],
        ['Đinh Quốc Bảo', 'Bep', 'Bếp chính'],
        ['Cao Khánh Chi', 'Bar', 'Pha chế'],
        ['Tạ Duy Long', 'Phuc vu', 'Tiếp đón'],
    ];

    private const AREAS = ['Sân tre', 'Hiên gỗ', 'Gác mái', 'Vườn trúc', 'Ven hồ', 'Phố cổ', 'Sảnh sen',
        'Ban công', 'Dưới giàn hoa', 'Sân thượng', 'Nhà kính', 'Phòng riêng', 'Góc xanh'];

    private CarbonImmutable $now;
    private int $branch;
    private array $staff = [];
    private array $shifts = [];
    private array $shiftStarts = [];
    private array $dishes = [];

    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new RuntimeException('Chỉ nạp mẫu trên môi trường local hoặc testing.');
        }

        DB::transaction(function () {
            $branch = DB::table('CO_SO')->where('TrangThai', 'Dang hoat dong')
                ->orderBy('MaCS')->lockForUpdate()->first();
            if (!$branch) {
                throw new RuntimeException('Cần có cơ sở đang hoạt động trước khi nạp mẫu.');
            }
            if (DB::table('NHAT_KY')->where('DoiTuong', self::MARKER)->lockForUpdate()->exists()) {
                $count = $this->completeDemoPhones();
                $this->command?->info("Đã có bộ mẫu Nhóm 8. Bổ sung $count số điện thoại mẫu còn thiếu.");
                return;
            }

            $this->now = CarbonImmutable::now();
            $this->branch = $branch->MaCS;
            $roles = DB::table('VAI_TRO')->pluck('MaVaiTro', 'TenVaiTro');
            foreach (self::STAFF as $i => [$name, $role, $position]) {
                if (!isset($roles[$role])) {
                    throw new RuntimeException("Thiếu vai trò $role. Hãy chạy RolePermissionSeeder trước.");
                }
                $this->employee($i, $name, $roles[$role], $position);
            }
            foreach (self::MENU as $i => [$category, $dish, $price, $ingredient, $supplier]) {
                $department = $i < 7 ? 'Bep' : 'Bar';
                $group = $this->add('DANH_MUC_MON', ['TenDM' => "$category · M08", 'NoiCheBien' => $department]);
                $id = $this->add('MON', ['TenMon' => $dish, 'MaDM' => $group, 'DonViTinh' => $i < 7 ? 'Đĩa' : 'Ly']);
                DB::table('GIA_MON_CO_SO')->insert(['MaCS' => $this->branch, 'MaMon' => $id, 'DonGia' => $price]);
                $this->dishes[$i] = $id;
                $this->inventory($i, $id, $ingredient, $supplier, $department);
                $this->finance($i, $category);
            }
            foreach (self::AREAS as $i => $area) {
                $this->service($i, $area);
            }
            $this->add('NHAT_KY', ['HanhDong' => 'SEED', 'DoiTuong' => self::MARKER,
                'NoiDungThayDoi' => "Nạp 13 bộ dữ liệu mẫu tại $branch->TenCS"]);
            $this->command?->info("Đã thêm 13 bộ mẫu tại $branch->TenCS.");
        });
    }

    private function demoPhone(int $index): string
    {
        // Số giả lập thuộc dải 555-0100 đến 555-0199 dành cho minh họa.
        return sprintf('+120255501%02d', $index);
    }

    private function completeDemoPhones(): int
    {
        $updated = 0;
        foreach (self::GUESTS as $i => $name) {
            $updated += DB::table('KHACH_HANG')
                ->where('GhiChu', self::GUEST_NOTE)
                ->where('HoTen', $name)
                ->where(function ($q) {
                    $q->whereNull('SDT')->orWhere('SDT', '');
                })
                ->update(['SDT' => $this->demoPhone($i)]);
        }

        return $updated;
    }

    private function add(string $table, array $fields): int
    {
        return DB::table($table)->insertGetId($fields);
    }

    private function employee(int $i, string $name, int $role, string $position): void
    {
        $code = sprintf('m08_%02d', $i + 1);
        $job = $this->add('VI_TRI', ['TenVT' => "$position · M08"]);
        $start = $this->now->subMonths(16 + $i)->startOfMonth();
        $salary = 7500000 + 300000 * $i;
        $id = $this->staff[$i] = $this->add('NHAN_VIEN', ['HoTen' => $name, 'MaVT' => $job,
            'MaCS' => $this->branch, 'Email' => "$code@example.invalid", 'NgayVaoLam' => $start,
            'NgaySinh' => $start->subYears(22 + $i)]);
        $account = $this->add('TAI_KHOAN', ['TenDangNhap' => $code, 'MaNV' => $id, 'MaVaiTro' => $role,
            'TrangThai' => 'Khoa', 'MatKhauHash' => Hash::make(Str::random(48))]);
        $this->add('HOP_DONG', ['MaNV' => $id, 'LoaiHD' => 'Không xác định thời hạn',
            'NgayBD' => $start, 'LuongCoBan' => $salary]);
        $hour = 8 + $i % 7;
        $shift = $this->shifts[$i] = $this->add('CA_LAM', ['TenCa' => "Ca $position · M08",
            'MaCS' => $this->branch, 'GioVao' => "$hour:00:00", 'GioRa' => ($hour + 8).':00:00']);
        // Dùng ca đã kết thúc gần nhất để thanh toán nằm trong kỳ đối soát.
        $today = $this->now->setTime($hour, 0);
        $in = $this->shiftStarts[$i] = $today->addHours(8)->isFuture() ? $today->subDay() : $today;
        $this->add('CHAM_CONG', ['MaNV' => $id, 'MaCS' => $this->branch, 'MaCa' => $shift,
            'Ngay' => $in, 'GioVao' => $in, 'GioRa' => $in->addHours(8)]);
        $this->add('BANG_LUONG', ['MaNV' => $id, 'KyLuong' => $this->now->startOfMonth(),
            'LuongCoBan' => $salary, 'PhuCap' => 500000, 'ThucLinh' => $salary + 500000,
            'TrangThai' => $i % 3 ? 'Nhap' : 'Cho ke toan']);
        $issues = ['Máy in mất kết nối', 'Cần kiểm tra Wi-Fi', 'Màn hình bị nhòe', 'Chuột không phản hồi'];
        $ticket = $this->add('TICKET_HO_TRO', ['MaCS' => $this->branch, 'MaTKGui' => $account,
            'MoTaSuCo' => $issues[$i % 4]." tại bộ phận $position (mẫu)", 'ThoiGianGui' => $this->now->subHours($i),
            'MucUuTien' => ['Thap', 'Trung binh', 'Cao'][$i % 3]]);
        $this->add('NHAT_KY', ['MaTK' => $account, 'HanhDong' => 'SEED', 'DoiTuong' => 'TICKET_HO_TRO',
            'NoiDungThayDoi' => "Tạo phiếu hỗ trợ mẫu #$ticket"]);
    }

    private function inventory(int $i, int $dish, string $ingredient, string $supplier, string $department): void
    {
        $stock = ['MaCS' => $this->branch, 'MaNV' => $this->staff[3]];
        $vendor = $this->add('NHA_CUNG_CAP', ['TenNCC' => "$supplier · M08"]);
        $item = $this->add('NGUYEN_LIEU', ['TenNL' => "$ingredient · M08", 'DonViTinh' => 'kg', 'TonToiThieu' => 10]);
        $this->add('DINH_MUC', ['MaMon' => $dish, 'MaNL' => $item, 'DinhLuong' => $i < 7 ? 0.25 : 0.1, 'DonViTinh' => 'kg']);
        $qty = 12 + $i;
        $cost = 15000 + 2000 * $i;
        $date = $this->now->subDays(2);
        $po = $this->add('DON_DAT_HANG', ['MaCS' => $this->branch, 'MaNV' => $this->staff[4],
            'MaNVDuyet' => $this->staff[8], 'MaNCC' => $vendor, 'TrangThai' => 'Da nhan du',
            'NgayLap' => $date->subDay(), 'NgayGiaoDuKien' => $date]);
        $this->add('CT_DON_DAT_HANG', ['MaPO' => $po, 'MaNL' => $item, 'SoLuong' => $qty, 'DonGia' => $cost]);
        $receipt = $this->add('PHIEU_NHAP_KHO', $stock + ['MaPO' => $po, 'MaNCC' => $vendor,
            'NgayNhap' => $date, 'TrangThai' => 'Da xac nhan', 'MaNVXacNhan' => $this->staff[3]]);
        $batch = $this->add('CT_PHIEU_NHAP', ['MaPN' => $receipt, 'MaNL' => $item, 'SoLuongNhap' => $qty,
            'SoLuongCon' => $qty - 5, 'DonGia' => $cost, 'HanSuDung' => $date->addDays(7 + $i)]);
        $issue = $this->add('PHIEU_XUAT_KHO', $stock + ['BoPhanNhan' => $department, 'NgayXuat' => $date->addHour(),
            'TrangThai' => 'Da xuat', 'MaNVDuyet' => $this->staff[2]]);
        $this->add('CT_PHIEU_XUAT', ['MaPX' => $issue, 'MaCTPN' => $batch, 'SoLuongXuat' => 5]);
        $check = $this->add('PHIEU_KIEM_KE', $stock + ['NgayKK' => $date->addHours(2), 'TrangThai' => 'Da xac nhan']);
        $this->add('CT_PHIEU_KIEM_KE', ['MaKK' => $check, 'MaNL' => $item, 'SoLuongSoSach' => $qty - 5,
            'SoLuongThucTe' => $qty - 5, 'ChenhLech' => 0]);
    }

    private function finance(int $i, string $group): void
    {
        $this->add('KE_HOACH_NGAN_SACH', ['TenKH' => "Ngân sách $group · M08", 'MaCS' => $this->branch,
            'KyKeHoach' => $this->now->format('Y-m'), 'SoTien' => ($i + 2) * 1000000, 'MaNVLap' => $this->staff[5]]);
        $this->add('KHUYEN_MAI', ['TenKM' => "Tuần lễ $group · M08", 'HinhThuc' => 'Phan tram',
            'GiaTri' => 5 + 5 * ($i % 3), 'NgayBD' => $this->now, 'NgayKT' => $this->now->addDays(14),
            'NganSach' => 2000000, 'MaNV' => $this->staff[7]]);
        $this->add('PHIEU_THU_CHI', ['MaCS' => $this->branch, 'MaNV' => $this->staff[5],
            'MaNVDuyet' => $this->staff[2], 'TrangThai' => 'Da duyet', 'Loai' => 'Chi',
            'NgayLap' => $this->now->subHours($i), 'NoiDung' => "In thực đơn $group · M08", 'SoTien' => 50000 + 5000 * $i]);
    }

    private function service(int $i, string $area): void
    {
        $zone = $this->add('KHU_VUC', ['MaCS' => $this->branch, 'TenKV' => "$area · M08"]);
        $number = sprintf('M08-%02d', $i + 1);
        $table = $this->add('BAN', ['MaKV' => $zone, 'SoBan' => $number, 'SoCho' => 4 + 2 * ($i % 3),
            'TrangThai' => 'Dang phuc vu']);
        $guest = $this->add('KHACH_HANG', [
            'HoTen' => self::GUESTS[$i], 'SDT' => $this->demoPhone($i), 'GhiChu' => self::GUEST_NOTE,
        ]);
        $arrival = $this->now->addDay()->setTime(17 + $i % 4, 30);
        $reservation = $this->add('DAT_BAN', ['MaKH' => $guest, 'MaNV' => $this->staff[12],
            'ThoiGianDen' => $arrival, 'ThoiGianKetThucDuKien' => $arrival->addHours(2),
            'SoNguoi' => 2 + 2 * ($i % 3), 'TrangThai' => $i % 2 ? 'Cho xac nhan' : 'Da xac nhan']);
        DB::table('DAT_BAN_BAN')->insert(['MaDatBan' => $reservation, 'MaBan' => $table]);

        $this->paidOrder($i, $table);
        $opened = $this->now->subMinutes(16 + $i);
        $order = $this->add('PHIEU_ORDER', ['MaBan' => $table, 'MaNV' => $this->staff[1],
            'ThoiGianTao' => $opened, 'TrangThai' => 'Da gui']);
        foreach ([$i % 7, 7 + $i % 6] as $offset => $index) {
            $stage = ($i + $offset) % 4;
            $this->add('CHI_TIET_ORDER', ['MaOrder' => $order, 'MaMon' => $this->dishes[$index],
                'SoLuong' => 1 + $i % 3, 'DonGia' => self::MENU[$index][2],
                'TrangThaiMon' => ['Cho che bien', 'Da nhan', 'Dang che bien', 'Hoan tat'][$stage],
                'ThoiGianNhan' => $stage >= 1 ? $opened->addMinute() : null,
                'ThoiGianBatDauCheBien' => $stage >= 2 ? $opened->addMinutes(3) : null,
                'ThoiGianHoanTat' => $stage === 3 ? $opened->addMinutes(12) : null]);
        }
        $messages = ['Đổi ghế bị lệch', 'Kiểm tra quạt', 'Bổ sung khăn giấy', 'Giảm âm lượng nhạc'];
        $this->add('PHIEU_KHIEU_NAI', ['MaBan' => $table, 'MaNV' => $this->staff[1],
            'MoTa' => $messages[$i % 4]." tại bàn $number", 'ThoiGianTiepNhan' => $opened->addMinutes(5),
            'TrangThai' => ['Moi tiep nhan', 'Dang xu ly', 'Da xu ly'][$i % 3],
            'HuongXuLy' => $i % 3 === 2 ? 'Đã hỗ trợ và xác nhận với khách' : null]);
    }

    private function paidOrder(int $i, int $table): void
    {
        $paid = $this->shiftStarts[$i]->addHours(5)->addMinutes(3 * $i);
        $order = $this->add('PHIEU_ORDER', ['MaBan' => $table, 'MaNV' => $this->staff[1],
            'ThoiGianTao' => $paid->subHour(), 'TrangThai' => 'Da thanh toan']);
        $qty = 2 + $i % 3;
        $price = self::MENU[$i][2];
        $total = $qty * $price;
        $line = $this->add('CHI_TIET_ORDER', ['MaOrder' => $order, 'MaMon' => $this->dishes[$i],
            'SoLuong' => $qty, 'DonGia' => $price, 'TrangThaiMon' => 'Hoan tat',
            'ThoiGianNhan' => $paid->subMinutes(58), 'ThoiGianBatDauCheBien' => $paid->subMinutes(55),
            'ThoiGianHoanTat' => $paid->subMinutes(40)]);
        $cashier = $this->staff[0];
        $cash = $i % 2 === 0;
        $report = $this->add('BAO_CAO_CUOI_CA', ['MaCS' => $this->branch, 'MaCa' => $this->shifts[$i],
            'NgayCa' => $paid, 'MaNVBanGiao' => $cashier, 'TienMat' => $cash ? $total : 0,
            'KhongTienMat' => $cash ? 0 : $total]);
        $invoice = $this->add('HOA_DON', ['MaNV' => $cashier, 'MaCa' => $this->shifts[$i],
            'MaBC' => $report, 'NgayLap' => $paid, 'TongTien' => $total]);
        $this->add('CT_HOA_DON', ['MaHD' => $invoice, 'MaCTOrder' => $line, 'SoLuong' => $qty, 'ThanhTien' => $total]);
        $this->add('THANH_TOAN', ['MaHD' => $invoice, 'MaNV' => $cashier, 'MaYeuCau' => (string) Str::uuid(),
            'HinhThuc' => $cash ? 'Tien mat' : 'Chuyen khoan', 'SoTien' => $total,
            'ThoiGian' => $paid, 'TrangThaiGD' => 'Thanh cong']);
        DB::table('HOA_DON')->where('MaHD', $invoice)->update(['TrangThai' => 'Da thanh toan']);
    }
}
