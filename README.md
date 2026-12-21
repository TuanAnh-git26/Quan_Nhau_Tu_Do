# Quán Nhậu Tự Do · Nhóm 8

Bản đối chiếu báo cáo, phát triển từ commit d986cdb. Laravel 12, Sanctum, Vue 3, Vite và MySQL/MariaDB. 42 bảng nghiệp vụ và bảng quản lý migration của Laravel. Tài liệu Tuần 4 trong docs mô tả phiên bản cũ.

## 1. Cài mới trên Windows và XAMPP

Cần PHP 8.2 trở lên có pdo_mysql, mbstring, openssl, fileinfo, xml, curl, Composer 2, Node.js 22.12 trở lên và npm. Đã thử với MariaDB 11.8.10. Tài khoản database cần quyền tạo trigger. Tạo database rỗng tên quan_nhau_tu_do, bộ ký tự utf8mb4.

Từ thư mục backend chạy trong Command Prompt.

```bat
composer install
copy .env.example .env
php artisan key:generate
```

Cập nhật DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME và DB_PASSWORD trong .env trước khi chạy các lệnh sau. Dùng cùng múi giờ Việt Nam trên PHP và máy chủ database.

```bat
php artisan config:clear
php artisan migrate --seed
php artisan qntd:make-admin quantri
php artisan serve --host=127.0.0.1 --port=8000
```

Migration đầu tiên tự đọc database/schema_mysql.sql. Hai migration sau bổ sung mã đồng bộ và ràng buộc nghiệp vụ. Không nạp SQL lần thứ hai. Chạy database/check_42_tables.sql để kiểm tra số bảng.

Từ thư mục frontend trong cửa sổ khác chạy các lệnh sau.

```bat
copy .env.example .env
npm ci
npm run dev
```

Mở thêm một cửa sổ ở frontend và chạy `npm run live`. Truy cập http://127.0.0.1:5173. Đăng nhập quản trị, tạo nhân viên và tài khoản theo vai trò trong cùng cơ sở. Tài khoản quản trị tổ chức dữ liệu và cấp quyền. Dùng tài khoản nghiệp vụ tương ứng để lập và duyệt.

## 2. Cập nhật dự án đã có dữ liệu

1. Sao lưu database cùng tệp .env trước khi nâng cấp. Giữ nguyên APP_KEY. Kiểm tra trên bản sao trước. Không chạy migrate:fresh.
2. Ở backend chạy `composer install`, `php artisan config:clear` và `php artisan migrate:status`. Nếu đã dùng Laravel migration từ đầu, chạy `php artisan migrate`. Nếu trước đây chỉ nhập SQL thủ công, đối chiếu schema trước và chỉ chạy migration còn thiếu với `php artisan migrate --path=database/migrations/TEN_FILE.php`. Không chạy lại migration tạo 42 bảng trên database đã có bảng.
3. Trước migration 000003, kiểm tra mã cổng trùng bằng `SELECT MaGiaoDichCong, COUNT(*) FROM THANH_TOAN WHERE MaGiaoDichCong IS NOT NULL GROUP BY MaGiaoDichCong HAVING COUNT(*) > 1`. Đối soát dữ liệu nếu có trùng. Kiểm tra các phiếu nháp cũ thiếu lý do nhập không PO.
4. Chạy `php artisan db:seed --class=RolePermissionSeeder` nếu thiếu quyền mẫu. Seeder chỉ bổ sung quyền. Rà lại quyền đã gán trước đó.
5. Thêm LIVE_NOTIFICATIONS=true vào backend/.env. Giữ SANCTUM_STATEFUL_DOMAINS có 127.0.0.1:5173,localhost:5173. Ở frontend chạy `npm ci` và khởi động lại các tiến trình như mục 1.

## 3. Kiểm tra nghiệp vụ

- Phục vụ đặt bàn. VITE_HOLD_MINUTES mặc định 120 phút, có thể chỉnh giờ kết thúc trước khi lưu. Phục vụ và Thu ngân có bộ lọc bàn, ngày và trạng thái trong danh sách order tương ứng.
- Migration 000007 bổ sung các cột có thể để trống trên bốn bảng hiện có. Không cần nhập lại SQL. Với cơ sở đã tùy chỉnh quyền, kiểm tra UC2.4 của Giám sát trong Quản trị và hỗ trợ. Migration giữ nguyên phân quyền đã lưu.
- Mua hàng lập và trình PO. Ban giám đốc duyệt hoặc từ chối bằng tài khoản riêng. Mua hàng chọn **Gửi email PO** sau khi duyệt. Đặt `MAIL_MAILER=smtp` và cấu hình `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` trong backend/.env, sau đó chạy `php artisan config:clear`. Dùng hộp thư thử khi demo. Trạng thái Đã gửi ghi nhận máy chủ SMTP chấp nhận thư, chưa xác nhận nhà cung cấp đã đọc. Khi gặp lỗi kết nối, kiểm tra nhật ký máy chủ thư trước khi gửi lại.
- Kho có thể nhập theo PO đã duyệt, đã gửi hoặc đang nhận một phần. Với PO 10 kg nhận 13 kg, Mua hàng mở Nhập kho, ghi lý do và duyệt hoặc từ chối 3 kg vượt. Kho xác nhận phiếu để cộng 13 hoặc 10 kg tương ứng. Nếu từ chối toàn bộ do chất lượng hoặc quá hạn, hệ thống lưu phiếu đã hủy và lý do, không tạo lô. Sau đợt giao thiếu, Mua hàng có thể hẹn ngày giao tiếp.
- Khi toàn bộ món hợp lệ đã hoàn tất, Phục vụ chọn **Yêu cầu thanh toán** trong chi tiết order. Thu ngân xem yêu cầu ưu tiên theo thứ tự đến. Lập hóa đơn sẽ gỡ yêu cầu. Thay đổi món làm mất hiệu lực yêu cầu cũ. Thu tiền vẫn cần UC5.4. Giám sát có UC5.6 vào đối soát cuối ca, UC6.3 vào chấm công, UC6.4 mới xem được bảng lương.
- Báo cáo tài chính tách giá trị nhập, xuất trong kỳ và giá trị tồn hiện tại theo giá của lô. Không cộng các giá trị này vào dòng tiền. Đối chiếu khuyến mãi bằng doanh thu thuần của hóa đơn đã thanh toán so với khoảng thời gian liền trước.
- Kho lập hai nháp 8 kg cho PO 10 kg. Sau khi xác nhận phiếu đầu, phiếu sau bị chặn. Hủy nháp và lập lại theo phần còn lại. Nhập không PO cần chứng từ, lý do và người xác nhận. Đối chiếu theo từng nguyên liệu, khóa PO khi cập nhật.
- Bếp hoặc Bar chọn nguyên liệu và gửi đề nghị. PHIEU_XUAT_KHO.DeNghi lưu các dòng đề nghị dạng JSON. Kho xác nhận trong Xuất kho FIFO. Chỉ bước này phân bổ lô và trừ tồn. Nếu thiếu hàng, phiếu vẫn chờ. Nút in dùng hộp thoại trình duyệt cho danh sách đang hiển thị.
- Thu ngân giảm thủ công cần lý do và Giám sát cùng cơ sở xác nhận bằng mật khẩu. Hóa đơn đã chốt được bảo vệ bằng trigger, cho phép gắn báo cáo cuối ca một lần.
- Nhân sự lập, sửa và trình lương. Kế toán trả hoặc chốt. Bản này chặn kỳ không có bản ghi công hoặc có ca thiếu giờ mà không đăng ký nghỉ. Chưa thể suy ra ca bị bỏ hẳn khỏi dữ liệu khi không có lịch độc lập để so sánh.

## 4. Mất mạng và WebSocket

### Đồng bộ 13 màn hình trên nhiều máy

Laravel gửi tín hiệu sau khi API ghi dữ liệu thành công. WebSocket chỉ truyền tên nhóm thay đổi. Mỗi trình duyệt tự gọi API theo tài khoản, quyền và cơ sở đang chọn. Màn hình đang mở cập nhật trong nền. Nếu đang sửa trong hộp thoại, ứng dụng chờ đóng hộp thoại để tránh mất nội dung. Màn hình ẩn cập nhật khi mở lại. Thay đổi trực tiếp qua phpMyAdmin không phát tín hiệu.

Để thử trong mạng LAN tin cậy, chạy các dịch vụ trên **một máy chủ**. Ví dụ máy chạy XAMPP có IPv4 `192.168.1.20`. Thay IP này bằng địa chỉ thực từ `ipconfig`.

1. Bật MySQL. Trong `backend/.env`, đặt `LIVE_NOTIFICATIONS=true` và bổ sung `192.168.1.20:5173` vào `SANCTUM_STATEFUL_DOMAINS` hiện có. Dùng `SESSION_DOMAIN` trống hoặc `null` cho cookie theo máy chủ. Chạy `php artisan config:clear` rồi `php artisan serve --host=127.0.0.1 --port=8000` ở thư mục backend.
2. Trong `frontend/.env` dùng `VITE_API_URL=/api`. Chạy `npm run live` trong một Terminal ở frontend. Trong Terminal PowerShell khác ở frontend, đặt `$env:VITE_DEV_HOST="0.0.0.0"` rồi chạy `npm run dev`. Chỉ cho phép cổng 5173 trong mạng riêng tin cậy. Giữ 8000, 8787 và MySQL nội bộ. Không dùng Vite dev để phục vụ Internet.
3. Trên cả hai máy vào `http://192.168.1.20:5173` và đăng nhập riêng. Mở Danh mục món ở máy B, dùng máy A thêm hoặc sửa danh mục thử. Máy B sẽ tự cập nhật nếu bộ lọc và trang hiện tại chứa bản ghi. Dùng F12 → Network → WS để kiểm tra kết nối `/live` có mã 101. Khi thay đổi mã nguồn, khởi động lại cả ba dịch vụ và tải lại các tab đang mở.

### Bản triển khai

Dùng `npm run build` để tạo PWA trong frontend/dist. Kiểm tra qua localhost hoặc HTTPS. Khi triển khai cần chuyển tiếp /api, /login và /sanctum tới Laravel, /live tới ws://127.0.0.1:8787 và cho phép nâng cấp kết nối WebSocket. Dịch vụ Node chỉ phát tín hiệu tải lại, dữ liệu nghiệp vụ lấy qua API có xác thực. Khi dịch vụ dừng, màn hình dùng chu kỳ dự phòng 5 giây. Vite dev dùng proxy có sẵn. Service Worker chỉ bật cho bản build.

Nạp phiên, sơ đồ bàn và thực đơn trước khi thử mất mạng. Chọn bàn trống, lập nháp và bấm gửi để lưu vào IndexedDB. Nháp chưa bấm gửi sẽ mất khi rời màn hình. Có thể xếp hàng món thêm trên order đã mở và yêu cầu thanh toán trên hóa đơn đang xem. Khi online, mở lại đúng tài khoản và cơ sở, kiểm tra mục Chờ đồng bộ. Cùng mã được dùng lại. Nếu giá thay đổi hoặc bàn không còn trống, kiểm tra thực tế trước khi bỏ yêu cầu và lập lại. Không xóa dữ liệu trình duyệt khi còn yêu cầu. Không dùng chung hồ sơ trình duyệt giữa các thiết bị không tin cậy.

## 5. Cổng thanh toán

Giao dịch tiền mặt được xác nhận trên máy chủ. Thẻ/QR mặc định chờ đối soát. Nút Tra cứu tại cổng gọi bộ kết nối HTTPS trên máy chủ. Cần nhà cung cấp hoặc dịch vụ trung gian có thể tra cứu theo MaYeuCau. Thiết lập PAYMENT_STATUS_URL và PAYMENT_STATUS_TOKEN riêng tại backend/.env rồi chạy `php artisan config:clear`. Không đưa token vào Vue hoặc Git.

Laravel gửi GET kèm tham số MaYeuCau và Bearer token. Phản hồi JSON từ dịch vụ đã xác thực cần khớp mã, tiền tệ, số tiền và có mã giao dịch ngoài duy nhất.

```json
{"MaYeuCau":"ma-cua-he-thong","MaGiaoDichCong":"ma-cua-cong","TienTe":"VND","SoTien":10000,"TrangThaiGD":"Thanh cong"}
```

Kết quả cuối được chấp nhận là Thanh cong hoặc That bai. Nếu chưa có cấu hình, không kết nối được hoặc dữ liệu không khớp, giữ chờ. Chưa có hợp đồng với cổng cụ thể, luồng tạo QR, gửi lệnh thu tiền và chữ ký riêng của nhà cung cấp cần kết nối riêng. Không dùng dữ liệu mô phỏng để xác nhận tiền thật.

## 6. Kiểm thử và vận hành

Tạo database rỗng quan_nhau_tu_do_test. Sao chép .env thành .env.testing, chỉnh APP_ENV=testing và DB_DATABASE=quan_nhau_tu_do_test, tắt LIVE_NOTIFICATIONS, bỏ thông tin cổng thật. Kiểm tra biến môi trường hệ điều hành không ghi đè cấu hình thử. Chạy trong backend.

```bat
php artisan config:clear
php artisan migrate --env=testing
vendor\bin\phpunit
```

Đã kiểm tra 14 test, 79 assertions với PHP 8.5.14 và MariaDB 11.8.10. Kiểm thử thanh toán dùng phản hồi HTTP giả lập. Bản build Vue đã tạo service worker. Kiểm tra trình duyệt với API giả lập bao gồm 5 màn hình và hàng đợi mất mạng. Cần thử lại cổng thật, máy in, chính sách lưu dữ liệu và tải nhiều thiết bị tại quán.

Để đáp ứng NFR07, cấu hình tác vụ ngoài ứng dụng chạy hằng ngày. Dùng mariadb-dump hoặc mysqldump với --single-transaction --triggers và tài khoản sao lưu. Lưu bản sao ở nơi tách khỏi máy chủ, giới hạn quyền đọc, theo dõi lỗi và định kỳ khôi phục vào database thử. Không có lịch tự chạy trên máy của nhóm trong gói nguồn.
