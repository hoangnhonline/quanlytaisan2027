# Quản lý tài sản Phú Quốc

Hệ thống quản lý bất động sản cho chủ nhà ở xa. Laravel 13, Filament 5, MySQL 8.

Đã có **bước 1** (khung dự án, đăng nhập, phân quyền, nhật ký), **bước 2** (chủ nhà, tài sản, tỷ lệ, giấy tờ), **bước 3** (sổ cái), **bước 4** (hợp đồng thuê, điện nước, hóa đơn, thu tiền), **bước 5** (sửa chữa, cổng chủ nhà duyệt phương án) và **bước 6** (đối soát, chuyển tiền cho chủ nhà, trừ cọc, rút doanh thu, cổng chủ nhà đầy đủ).

## Cần có

- PHP 8.3 trở lên, có các extension `intl`, `pdo_mysql`, `mbstring`, `zip`
- MySQL 8.0 hoặc MariaDB 10.11 (bản đi kèm XAMPP 8.3)
- Composer 2

Không cần Node.js.

## Cài đặt

Tạo database trước:

```sql
CREATE DATABASE quan_ly_tai_san CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Rồi chạy:

```sh
cp .env.example .env        # điền DB_USERNAME, DB_PASSWORD
composer install
php artisan key:generate
php artisan migrate
php artisan app:tao-giam-doc
php artisan serve
```

- Trang quản trị: http://localhost:8000/quan-tri
- Cổng chủ nhà: http://localhost:8000/chu-nha

`composer install` lần đầu tạo `composer.lock`. Hãy commit tệp này để các máy dùng cùng phiên bản.

### Nâng từ bản trước

Chép đè mã nguồn mới lên thư mục cũ, giữ nguyên tệp `.env`, rồi chạy:

```sh
composer dump-autoload
php artisan migrate
php artisan optimize:clear
```

Các bước chỉ thêm bảng mới, không đổi bảng cũ.

### Lỗi khi tạo trigger

Nếu `migrate` báo MySQL chưa cho phép tạo trigger, quản trị máy chủ chạy lệnh dưới rồi `migrate` lại:

```sql
SET PERSIST log_bin_trust_function_creators = 1;
```

## Phân quyền

Quyền nằm ở `app/Enums/Role.php`, tên quyền ở `app/Enums/Permission.php`. Kiểm tra bằng Gate:

```php
Gate::authorize(Permission::RecordMoney);
```

- Tài khoản chỉ khóa, không xóa.
- Hệ thống luôn giữ ít nhất một giám đốc đang hoạt động.
- Tài khoản chủ nhà bắt buộc gắn với một chủ nhà.

## Tỷ lệ

Lấy tỷ lệ qua `App\Services\RateResolver`, không đọc thẳng bảng `commission_rules`:

```php
$percent = app(RateResolver::class)->get($property, CommissionKind::ChoThue); // "10.00"
```

- Tỷ lệ của tài sản được ưu tiên, không có thì lấy của chủ nhà.
- Thiếu cả hai thì `get()` báo lỗi `MissingRateException`; `find()` trả về `null`.
- Đổi tỷ lệ là thêm dòng mới. Dòng cũ không sửa, không xóa.

## Sổ cái

Mọi khoản tiền ghi qua `App\Ledger\MoneyFlows`, không ghi thẳng vào bảng `ledger_*`:

```php
app(MoneyFlows::class)->receiveRent($property, 12_000_000, 716_000, '10.00', key: "payment:{$payment->id}", source: $invoice);
```

- Tiền là số nguyên đồng. Phần trăm tính bằng số nguyên, nửa đồng làm tròn lên.
- `key` chống ghi trùng: gọi lại cùng khóa và cùng nội dung thì trả về giao dịch cũ.
- Không chi quá số tiền đang giữ hộ. Tiền ứng tính riêng từng việc sửa, tiền cọc tính riêng từng hợp đồng.
- Ghi sai thì gọi `Ledger::reverse($transaction, $lyDo)`. Không sửa, không xóa.
- Lỗi nghiệp vụ là `LedgerException`, nội dung hiển thị được cho người dùng.

`config/database.php` đặt `isolation_level` là `READ COMMITTED`. **Không đổi về mặc định:** mặc định của MySQL đọc số liệu cũ sau khi chờ khóa, khiến hai thao tác cùng lúc có thể chi quá số dư.

Kiểm tra nợ có, số dư âm và xem số dư:

```sh
php artisan app:kiem-tra-so-cai
```

Nạp dữ liệu ví dụ, chỉ trên máy test vì sổ cái không xóa được:

```sh
php artisan db:seed --class=LedgerDemoSeeder
```

## Hợp đồng và hóa đơn

Lập và thay đổi qua `App\Billing\LeaseService` và `App\Billing\InvoiceService`, không ghi thẳng vào bảng.

- Kỳ thu dài một tháng, tính từ ngày bắt đầu hợp đồng. Kỳ cuối lẻ tính theo số ngày.
- Tỷ lệ cho thuê được chốt lúc lập hợp đồng.
- Khách trả thiếu: trừ điện nước trước, rồi đến tiền thuê. Hoa hồng chỉ tính trên tiền thuê thực thu.
- Điều khoản tiền không sửa sau khi lập. Nhập sai thì hủy khi chưa thu tiền, rồi lập lại.
- Thay đồng hồ điện nước giữa hợp đồng chưa được hỗ trợ: chỉ số mới không được nhỏ hơn chỉ số cũ.

Tác vụ hằng ngày lập hóa đơn đến kỳ, đóng hợp đồng hết hạn và cập nhật phòng trống, chạy lúc 05:30. Trên máy chủ, thêm cron:

```sh
* * * * * cd /duong-dan && php artisan schedule:run >> /dev/null 2>&1
```

Trên máy test, chạy tay `php artisan app:hang-ngay` hoặc bấm "Lập hóa đơn đến kỳ".

## Sửa chữa

Thay đổi qua `App\Repairs\RepairService`: soạn → chủ nhà duyệt → chủ nhà ứng đủ → thi công → nghiệm thu → hoàn hoặc giữ tiền dư.

- Chỉ tài khoản của đúng chủ nhà duyệt được. Giám đốc cũng không duyệt thay.
- Bản đã gửi không sửa; chỉnh là tạo bản mới. Quyết định của chủ nhà không sửa, không xóa.
- Mức duyệt và thực chi tính theo tiền làm; phí quản lý cộng thêm theo tỷ lệ chốt lúc gửi.
- Việc khẩn cấp chi từ quỹ dự phòng, trong hạn mức mỗi lần (gồm phí) cài ở trang chủ nhà.
- Thông báo chỉ hiện trong hệ thống (biểu tượng chuông), chưa gửi Zalo hay email.

## Đối soát và duyệt chi

Sao kê lập qua `App\Settlement\StatementService`, các khoản cần duyệt qua `App\Settlement\MoneyOrderService`.

- Luồng tháng: lập sao kê → kế toán gửi duyệt kèm số tiền chuyển → giám đốc duyệt (kỳ được chốt, chủ nhà xem được) → chuyển khoản và nhập mã giao dịch.
- Mỗi bút toán chỉ nằm trong một sao kê. Khoản ghi trễ sau khi chốt tự vào kỳ sau, kỳ đã chốt không đổi.
- Người lập không tự duyệt được, cả ứng dụng và database cùng chặn.
- Trừ cọc vào hóa đơn còn nợ thì tính hoa hồng như khách trả tiền thuê; trừ cọc vì hư hỏng thì chủ nhà nhận đủ.
- Rút doanh thu không quá số hoa hồng và phí đã ghi nhận.
- Tác vụ hằng ngày tự lập bản nháp sao kê của tháng trước.

Nạp một chủ nhà ví dụ có đủ số liệu, chỉ trên máy test vì sổ cái không xóa được. Lệnh in ra email và mật khẩu để đăng nhập thử:

```sh
php artisan db:seed --class=PortalDemoSeeder
```

## Giấy tờ

Tệp nằm trong `storage/app/private/documents`, chỉ mở được qua đường dẫn có thời hạn 30 phút và phải đăng nhập đúng quyền. Khi sao lưu, sao lưu cả thư mục này cùng database.

## Nhật ký

Thêm trait `Auditable` vào model để tự ghi khi tạo, sửa, xóa. Trường nhạy cảm khai báo trong `$auditRedacted`.
Nhật ký chỉ được thêm: model và trigger MySQL cùng chặn sửa, xóa. Người có quyền quản trị MySQL vẫn gỡ được trigger, nên tài khoản đó cần giữ riêng.

`Model::query()->update()` và `DB::table()` không kích hoạt trait. Dữ liệu cần nhật ký phải lưu qua model.

## Kiểm thử

Tạo database `quan_ly_tai_san_test` và cấp quyền cho cùng user, rồi chạy:

```sh
php artisan test
```

## Khi chạy thật

Đặt `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, dùng HTTPS. Giữ kỹ `APP_KEY`: mất khóa này thì không đọc lại được số tài khoản ngân hàng đã mã hóa.
"# quanlytaisan2027" 
