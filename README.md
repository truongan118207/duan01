# 👕 SHOP THỜI TRANG ONLINE (Fashion Shop)

Hệ thống website bán hàng thời trang hoàn chỉnh, hiện đại tích hợp API Giao hàng, API Giỏ hàng Ajax, Tra cứu vận đơn và Trang Quản trị viên (Admin).

---

## 🚀 Hướng Dẫn Cài Đặt & Chạy Trên XAMPP

1. Mở **XAMPP Control Panel** và nhấn **Start** hai dịch vụ:
   - **Apache**
   - **MySQL**
2. Đặt thư mục dự án vào: `C:\xampp\htdocs\shop_quan_ao`
3. Mở trình duyệt và truy cập:
   - 🏪 **Cửa hàng**: [http://localhost/shop_quan_ao/index.php](http://localhost/shop_quan_ao/index.php)
   - 🔍 **Tra cứu đơn hàng**: [http://localhost/shop_quan_ao/order_tracking.php](http://localhost/shop_quan_ao/order_tracking.php)
   - 🛠️ **Quản trị Admin**: [http://localhost/shop_quan_ao/admin/index.php](http://localhost/shop_quan_ao/admin/index.php)

> 💡 **Lưu ý**: Tệp `config.php` đã được tích hợp cơ chế **Auto-Migration tự động**. Khi bạn chạy lần đầu, hệ thống sẽ tự động tạo cơ sở dữ liệu `shop_quan_ao`, các bảng cần thiết và nạp sẵn sản phẩm mẫu mà không cần nhập thủ công file SQL!

---

## 🔐 Thông Tin Đăng Nhập Quản Trị (Admin)
- **Đường dẫn**: [http://localhost/shop_quan_ao/admin/login.php](http://localhost/shop_quan_ao/admin/login.php)
- **Tài khoản**: `admin`
- **Mật khẩu**: `123456`

---

## 🎟️ Danh Sách Mã Giảm Giá Mẫu
- `CHAOBAN`: Giảm 10% cho đơn từ 200.000 VNĐ.
- `FREESHIP`: Giảm 25.000 VNĐ phí vận chuyển cho đơn từ 300.000 VNĐ.
- `VIP50K`: Giảm 50.000 VNĐ cho đơn từ 500.000 VNĐ.

---

## 📂 Cấu Trúc Thư Mục Dự Án
```text
shop_quan_ao/
├── api/
│   ├── cart.php                # API xử lý Giỏ hàng Ajax (add/get/update/delete)
│   ├── coupon.php              # API kiểm tra và áp dụng mã giảm giá
│   └── shipping.php            # API tính phí vận chuyển & thời gian dự kiến
├── admin/
│   ├── auth.php                # Kiểm tra phiên đăng nhập bảo mật
│   ├── login.php               # Trang đăng nhập Admin
│   ├── logout.php              # Đăng xuất an toàn
│   ├── index.php               # Dashboard thống kê, đơn hàng, kho sản phẩm
│   ├── add_product.php         # Thêm sản phẩm mới (Prepared Statement)
│   ├── edit_product.php        # Chỉnh sửa sản phẩm
│   ├── delete.php              # Xóa sản phẩm
│   ├── delete_order.php        # Xóa đơn hàng & chi tiết
│   ├── delete_consult.php      # Xóa/Đánh dấu yêu cầu tư vấn đã xử lý
│   └── update_order_status.php # Cập nhật trạng thái đơn hàng (Dropdown live update)
├── config.php                  # Kết nối MySQL & Auto-migrate database
├── index.php                   # Trang chủ mua sắm (Tìm kiếm, Danh mục, Banner 3D, Dark mode)
├── cart.php                    # Giỏ hàng, tính phí ship logistics, voucher & thanh toán
├── cart.js                     # Xử lý Modal chọn size/màu, kiểm tra kho & Ajax Cart
├── order_tracking.php          # Tra cứu vận đơn & tiến trình giao hàng trực quan
├── consult.php                 # Đăng ký nhận tư vấn chọn size & outfit
├── contact.php                 # Gửi liên hệ phản hồi
├── style.css                   # Thiết kế giao diện hiện đại, responsive & dark mode
└── logo.jpg                    # Logo cửa hàng
```
