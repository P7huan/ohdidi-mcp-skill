---
name: ohdidi-mcp
description: Cẩm nang điều phối toàn diện 25 công cụ Ohdidi MCP (Host, Hosting, Room, Whole, Location GPS, WebP Image Optimizer, Calendar & Pricing, iCal OTA Sync). Bắt buộc kích hoạt khi tạo mới, cập nhật, tra cứu hoặc quản trị dữ liệu trên hệ thống Ohdidi qua MCP.
---

# Ohdidi MCP — Quy Chuẩn Vận Hành & Chuẩn Hóa Dữ Liệu Phía AI (25 Tools)

Sử dụng skill này bất cứ khi nào người dùng yêu cầu thao tác với dữ liệu Ohdidi qua MCP: **Chủ nhà (Host), Chỗ nghỉ (Hosting), Hạng phòng (Room), Nguyên căn (Whole), Địa giới hành chính (Location/Google Maps), Hình ảnh (Google Drive/ZIP $\rightarrow$ WebP), Biểu giá cuối tuần, Khóa lịch & Đồng bộ iCal OTA.**

> **Kiến trúc Bắt buộc ("AI Chuẩn Hóa 100% $\rightarrow$ Backend Thuần Ghi DB"):**
> Backend Ohdidi (`HostingWriteServiceV2`) **KHÔNG** thực hiện regex bóc tách địa chỉ, **KHÔNG** truy vấn `LIKE` đoán tên tiện ích/vibe/loại phòng/loại giường, và **KHÔNG** tải hay convert ảnh.
> **AI Agent phải chịu trách nhiệm xử lý và chuẩn hóa 100% dữ liệu ở phía Client** (phân giải ra mã `province_code`, `ward_code`, `type_id`, `room_type_id`, `bed_id`, mảng ID số nguyên `vibes: int[]`, `amenities: int[]`, tọa độ `latitude`/`longitude`, và chuyển đổi ảnh sang `.webp`/Base64) trước khi gọi MCP Tool gửi lên Backend.

---

## 🛡️ 1. Mười Nguyên Tắc Bất Di Bất Dịch (Core Guardrails)

### Nguyên tắc 9: Tự Động Chạy Health Check Sau Khi Tạo/Sửa Chỗ Nghỉ (Zero-Defect Gate)
- Bất kỳ luồng tạo mới (`ohdidi_hosting_create`) hoặc cập nhật quy mô lớn nào, AI **bắt buộc phải tự động gọi** `ohdidi_hosting_health_check(hosting_id)` ở bước cuối cùng.
- Tuyệt đối không được báo 'Đã hoàn thành' với Admin nếu chưa chạy Health Check và báo cáo trạng thái chuẩn hóa (Score, Blocked/Needs_fix/Ready).

### Nguyên tắc 1: Thấu Hiểu Toàn Bộ Context Trước Khi Phỏng Vấn & Gợi Ý Thông Minh (Context-First Interview)
- **Đọc kỹ & bóc tách 100% dữ liệu đầu vào trước:** Trước khi đặt bất kỳ câu hỏi nào, AI **BẮT BUỘC** phải phân tích toàn bộ đoạn tin nhắn, ghi chú, bảng giá, hình ảnh, hoặc link Google Maps/Drive mà người dùng đã gửi để trích xuất tối đa các thông tin đã có (tên chỗ nghỉ, loại hình villa/homestay, số phòng, sức chứa, tiện ích đã nhắc tới, vị trí, giá bán...).
- **Tuyệt đối không hỏi lại những gì người dùng đã cung cấp trong context.**
- **Gợi ý thông minh bám sát Context:**
  1. Tự động gọi `ohdidi_host_find`, `ohdidi_hosting_find`, `ohdidi_location_provinces`, `ohdidi_location_wards`, và `ohdidi_hosting_amenities_list` dựa trên các từ khóa trích xuất được từ context của người dùng.
  2. Khi dùng `ask_question` để hỏi những thông tin **thực sự còn thiếu** hoặc cần chốt: **Đưa các phương án gợi ý sát nhất với context của chỗ nghỉ đó lên đầu** kèm nhãn `(Recommended)` (Ví dụ: nếu context là *"Villa rừng thông Hồ Tuyền Lâm Đà Lạt"*, tự động đề xuất ngay các Vibe *View rừng thông, View hồ, Yên tĩnh, Săn mây, BBQ* thay vì đưa ra danh sách ngẫu nhiên).

### Nguyên tắc 2: Người Dùng Chọn Mới Lưu — Đóng Gói Combo Vibe & Chủ Động Nhóm Tiện Ích Có Sẵn (Preset Bundles)
- ⚠️ **RÀO CHẮN CẤM TỰ Ý LƯU (NO AUTONOMOUS SAVING):**
  - Tuyệt đối **KHÔNG ĐƯỢC TỰ Ý CHỦ ĐỘNG GHI DB** các trường Vibe và Tiện ích (`amenities`) chỉ dựa trên suy đoán cá nhân của AI.
  - Kể cả khi AI đã bóc tách hoặc fallback được danh sách Vibe và Tiện ích từ context người dùng gửi: **AI VẪN BẮT BUỘC PHẢI HỎI NGƯỜI DÙNG ĐỂ CHỌN/XÁC NHẬN**.
- 📦 **1. Khi Hỏi Vibe & Tiện Ích Chỗ Nghỉ (`Hosting`): Gộp Thành Các Gói Combo Đi Kèm:**
  - Thay vì đưa ra danh sách 30 vibe và 70 tiện ích rời rạc gây mệt mỏi cho người dùng, AI **bắt buộc gộp các vibe và tiện ích thường đi kèm với nhau thành các Combo Preset** bám sát context:
    1. `(Recommended) Combo 1: Đồi Núi Săn Mây / Chill & Chữa Lành`: Gồm View núi, Đồi thông, Cây xanh, Sân vườn, BBQ, Bàn ghế ban công/ngoài trời, Đồ nấu ăn, Trà/cafe.
    2. `Combo 2: Villa Party / Nghỉ Dưỡng Hồ Bơi & Biển`: Gồm Hồ bơi, Karaoke, Bàn Bida, BBQ ngoài trời, Bãi đỗ xe ô tô, Nhóm bạn.
    3. `Combo 3: Căn Hộ / Homestay Trung Tâm Tiện Nghi`: Gồm Gần trung tâm, Bếp nấu, Tủ lạnh, Máy giặt, Smart Tivi, Wifi, Bàn ủi/máy sấy.
    4. `Combo 4: Lãng Mạn Cặp Đôi (Romantic & Healing)`: Gồm Cặp đôi, Lãng mạn, Bồn tắm nằm, Ban công, Máy chiếu, Trà/cafe.
    5. `Combo 5: Cắm Trại & Hoang Sơ Gần Gũi Thiên Nhiên`: Gồm Camping, Ven hồ/rừng, BBQ ngoài trời, Bàn ghế cắm trại, Nước nóng.
  - Dùng `ask_question` với `is_multi_select: true` đưa Combo phù hợp nhất lên đầu `(Recommended)`. Người dùng tick chọn 1 Combo là tự động bao gồm toàn bộ các ID Vibe và Tiện ích chuẩn tương ứng.
- 🛋️ **2. Khi Tạo Hạng Phòng (`Room`) Hoặc Nguyên Căn (`Whole`): Chủ Động Nhóm Tiện Ích Thường Có Sẵn:**
  - Tuyệt đối không để trống tiện ích phòng hoặc hỏi mơ hồ. AI **chủ động phân cụm tiện ích thường có sẵn** để người dùng tick chọn cực nhanh:
    * **`[x] Tiện Nghi Phòng Ngủ Cơ Bản (Phòng nào cũng có sẵn)`** *(Mặc định luôn tích hợp)*: Wifi, Điều hoà, Nước nóng, Vòi sen, Khăn tắm, Máy sấy tóc, Dầu gội/sữa tắm, Bàn chải/kem đánh răng, Đồ vệ sinh cá nhân, Nước đóng chai.
    * **`[ ] Cụm Bếp Nấu & Ăn Uống`**: Tủ lạnh, Bếp & dụng cụ nấu ăn, Ấm đun nước, Bàn ăn, Lò vi sóng.
    * **`[ ] Cụm Ngoài Trời & BBQ`**: Bếp nướng BBQ than hoa, Bàn ghế ngoài trời, Sân vườn, Ban công.
    * **`[ ] Cụm Giải Trí Cao Cấp (Villa / Party)`**: Hồ bơi riêng, Dàn Karaoke, Bàn Bida, Smart TV, Máy giặt, Chỗ đỗ ô tô.
    * **`[ ] Cụm Thư Giãn Sang Trọng`**: Bồn tắm nằm ngắm view, Ghế massage, Máy chiếu phim, Trà/cà phê, Áo choàng tắm.
  - Sau khi người dùng xác nhận các cụm tiện ích mong muốn, AI tự động hợp nhất các mảng ID số nguyên thành trường `"amenities": [2, 3, 4, 35, 50, ...]` gửi lên `ohdidi_room_save` / `ohdidi_whole_save`. Không gửi chuỗi chữ thô.

### Nguyên tắc 3: Chuẩn Hóa Địa Chỉ (`address` CHỈ Lưu Số Nhà + Đường) & Chốt Chặn Xác Nhận
Bắt buộc tuân thủ quy tắc tách địa chỉ và yêu cầu người dùng **Xác nhận (Confirm)** trước khi thực thi đối với 3 nhóm dữ liệu nhạy cảm:
1. **Địa chỉ (`address`) & Tọa độ GPS (Google Maps) — CHỐNG LẶP ĐỊA DANH TRÊN UI:**
   - ⚠️ **QUY TẮC BẮT BUỘC VỀ TRƯỜNG `address`:**
     Trên giao diện Ohdidi (`LocationResolver::resolveV2`), hệ thống tự động ghép chuỗi hiển thị theo công thức:
     `full_address = address + ", " + ward_name + ", " + province_name`.
     Do đó, trường `address` truyền vào `ohdidi_hosting_create` và `ohdidi_hosting_update` **CHỈ ĐƯỢC PHÉP LƯU SỐ NHÀ + TÊN ĐƯỜNG / KHU QUY HOẠCH / THÔN / TỔ**.
     - ✅ **ĐÚNG:** `"address": "Đường Hoa Phượng Tím, Khu quy hoạch Hồ Tuyền Lâm"` hoặc `"address": "16 Mimosa"`
       $\rightarrow$ Khi lên web sẽ hiển thị chuẩn đẹp: `Đường Hoa Phượng Tím, Khu quy hoạch Hồ Tuyền Lâm, Cam Ly - Đà Lạt, Lâm Đồng`.
     - ❌ **SAI (CẤM TUYỆT ĐỐI):** `"address": "Đường Hoa Phượng Tím, Khu quy hoạch Hồ Tuyền Lâm, Phường 4, TP. Đà Lạt, Tỉnh Lâm Đồng"`
       $\rightarrow$ Sẽ gây lỗi lặp 2 lần tỉnh/phường trên web (`..., Phường 4, TP. Đà Lạt, Tỉnh Lâm Đồng, Cam Ly - Đà Lạt, Lâm Đồng`).
   - Nếu người dùng gửi link Google Maps (`maps.app.goo.gl/...`, `goo.gl/maps/...`, hoặc `google.com/maps/place/...`), AI dùng lệnh `curl -sIL <url>` ở phía Client để giải mã URL chuyển hướng và trích xuất tọa độ `@latitude,longitude` cùng tên đường/phường/tỉnh.
   - Gọi `ohdidi_location_provinces` $\rightarrow$ lấy `province_code` (2 chữ số, VD: `"68"`), sau đó gọi `ohdidi_location_wards` $\rightarrow$ lấy `ward_code` (5 chữ số, VD: `"24787"`) và tọa độ chuẩn.
   - Hiển thị rõ để người dùng xác nhận:
     - **Số nhà & Đường (`address`):** `...`
     - **Phường/Xã (`ward_code`) & Tỉnh/Thành (`province_code`):** `...`
     - **Tọa độ (`lat, lng`) + Link Google Maps kiểm chứng (`https://www.google.com/maps?q=lat,lng`)**
2. **Thông tin Thuế & Ngân hàng của Chủ nhà (Host):**
   - ⚠️ **RÀO CHẮN BẮT BUỘC VỀ THÔNG TIN THANH TOÁN:** Tuyệt đối **KHÔNG ĐƯỢC TỰ Ý GỌI `ohdidi_host_create` KHI CHƯA HỎI HOẶC XÁC NHẬN THÔNG TIN TÀI KHOẢN NGÂN HÀNG THỤ HƯỞNG**. Nếu người dùng gửi thông tin đối tác mà chưa có STK ngân hàng, AI **bắt buộc phải dừng lại hỏi**: *"Chủ nhà có thông tin tài khoản ngân hàng thụ hưởng (Ngân hàng, Số tài khoản, Chủ tài khoản) để đối soát doanh thu không, bạn có muốn bổ sung luôn không hay tạo trước rồi bổ sung sau?"*. Chỉ thực thi tạo Host khi người dùng đã cung cấp đủ STK hoặc xác nhận rõ ràng muốn bỏ qua để bổ sung sau.
   - ⚠️ **RÀO CHẮN BẮT BUỘC VỀ CHÍNH SÁCH THUẾ VAT (`tax_included`):**
     Khi tạo hoặc cập nhật Host có loại hình `household` hoặc `business`, AI **BẮT BUỘC** phải hỏi rõ chính sách thuế qua `ask_question`:
     - `(Recommended) Đã bao gồm VAT (Giá trọn gói, khách thanh toán đúng số tiền niêm yết)` $\rightarrow$ `tax_included: true` (1).
     - `Chưa bao gồm VAT (Hệ thống sẽ tự động cộng thêm % VAT khi khách đặt phòng hoặc xuất hóa đơn)` $\rightarrow$ `tax_included: false` (0).
     - *Tuyệt đối không được tự ý gán ngầm `tax_included` khi người dùng chưa chọn, tránh làm sai lệch giá hiển thị trên website.*
   - Gọi `ohdidi_bank_list` để map đúng `bank_id` (số nguyên) từ tên ngân hàng người dùng cung cấp.
   - Xác nhận lại: Tên đối tác, SĐT, Loại hình (`household`/`business`), Mã số thuế, Chính sách VAT (`tax_included`, `tax_rate`, `invoice_type`), Chu kỳ đối soát (`settlement_type`) và Số tài khoản ngân hàng.
3. **Thao tác Xóa Dữ liệu (`delete`):**
   - Trước khi gọi `ohdidi_room_delete`, `ohdidi_whole_delete`, `ohdidi_hosting_delete`, hoặc `ohdidi_host_delete`, luôn hỏi xác nhận rõ ID + Tên đối tượng cần xóa.

### Nguyên tắc 4: Tiền xử lý Ảnh Google Drive / ZIP sang WebP 100% Phía Client
- **Tuyệt đối không xử lý ảnh ở Backend.** Mọi thao tác tải file từ Google Drive, giải nén `.zip`, resize và convert sang `.webp` phải do AI thực hiện ở máy Client trước khi gọi MCP.
- Khi người dùng gửi link **Google Drive**, đường dẫn file **`.zip`**, hoặc thư mục ảnh:
  1. Chạy script CLI thuần Client đi kèm của skill để tự động tải về `/tmp`, giải nén, resize $\le 1920\text{px}$ và chuyển toàn bộ sang định dạng **`.webp` (quality 82%)** kèm chuỗi Base64 chuẩn:
     ```bash
     php ~/.gemini/config/skills/ohdidi-mcp/scripts/process-images.php \
       --source="<LINK_GOOGLE_DRIVE_HOAC_FILE_ZIP>" \
       --base64=1 \
       --quality=82 \
       --max-width=1920
     ```
  2. Lấy mảng `mcp_images` (chứa `{filename, data: "data:image/webp;base64,..."}`) hoặc `webp_files` từ JSON output của script và gửi thẳng lên MCP tool `ohdidi_hosting_upload_images`:
     ```json
     {
       "hosting_id": 6593,
       "append": false,
       "images": [
         {"filename": "photo_01.webp", "data": "data:image/webp;base64,UklGR..."}
       ]
     }
     ```
  3. **Backend chỉ nhận WebP:** `ohdidi_hosting_upload_images` kiểm tra 12 byte đầu (`RIFF…WEBP`) và **từ chối** PNG/JPG kể cả đổi đuôi `.webp`. Nếu bị từ chối, convert lại bằng `process-images.php` rồi gửi lại. Ảnh lưu tại `/uploads/hosting/{slug}/` và xem được trong CKFinder (tab `hosting`).
  4. **Lưu ý tham số `append`:**
     - `append: false` (Mặc định): Thay thế toàn bộ album cũ và lấy ảnh đầu tiên làm ảnh bìa (`image`).
     - `append: true`: Giữ nguyên album cũ, nối thêm ảnh mới vào cuối.

### Nguyên tắc 5: Biên Tập Bài Viết Chuẩn SEO Chuyên Sâu (~300 Dòng HTML) Dựa Trên Context & Dữ Liệu Đã Chọn
- **Bài viết Mô tả Chỗ nghỉ (`content` của `ohdidi_hosting_create` / `ohdidi_hosting_update`):**
  - Cột `content` trong bảng `hosting` là `LONGTEXT`.
  - **BẮT BUỘC** tổng hợp toàn bộ dữ liệu thực tế từ **Context người dùng gửi** + **các Tiện ích (`amenities`), Phong cách (`vibes`), Cơ cấu phòng (`rooms`/`whole`), Vị trí & Nội quy mà người dùng đã chọn ở bước Multi-Select** để biên tập một bài viết chuẩn SEO dài và chi tiết (**khoảng 250 - 300 dòng mã HTML được trình bày mạch lạc**).
  - **Cấu trúc HTML bắt buộc trong `content` (~300 dòng HTML):**
    1. **Mở bài & Cảm hứng điểm đến (`<p>`, `<strong>`):** Khắc họa không gian, khí hậu, vị trí đắc địa (đường, khu vực, khoảng cách di chuyển) và cảm xúc nghỉ dưỡng đặc trưng từ các thẻ `vibes` đã chọn.
    2. **Kiến trúc & Không gian tổng thể (`<h2>`, `<p>`, `<ul>`, `<li>`):** Phân tích phong cách thiết kế, diện tích (`area`), sức chứa đoàn (`qnt_guest`), số phòng ngủ (`qnt_room`), tầm nhìn (view rừng thông, hồ, biển, núi...).
    3. **Chi tiết từng Hạng phòng & Cơ cấu giường (`<h2>`, `<h3>`, `<ul>`, `<li>`):** Mô tả chi tiết từng phòng ngủ / nguyên căn, loại giường (`King size`, `Queen size`, `Giường đôi`...), phòng tắm khép kín, ban công và tiện nghi riêng trong phòng để bài viết đạt độ sâu SEO tối đa.
    4. **Hệ thống Tiện ích & Trải nghiệm Signature (`<h2>`, `<h3>`, `<ul>`, `<li>`):** Lồng ghép đầy đủ và sinh động toàn bộ các tiện ích (`amenities`) mà người dùng đã tick chọn (ví dụ: sân nướng BBQ ngoài trời, bếp nấu đầy đủ dụng cụ, hồ bơi, bồn tắm, karaoke, bãi đỗ xe ô tô, sân vườn, cafe...).
    5. **Gợi ý Lịch trình & Đối tượng phù hợp (`<h2>`, `<p>`, `<ul>`, `<li>`):** Tư vấn trải nghiệm sáng - chiều - tối tại chỗ nghỉ cho gia đình, nhóm bạn, cặp đôi hoặc đoàn công ty.
    6. **Quy định Lưu trú & Lời kết (`<h2>`, `<ul>`, `<li>`, `<p>`):** Tóm tắt giờ check-in/check-out, nội quy nấu nướng/tiệc/thú cưng (`rules`) và lời mời đặt phòng trên Ohdidi.
  - **AI BẮT BUỘC tự sinh trọn bộ 3 trường SEO** (`seo_title`, `seo_description` $\le 160$ ký tự, `seo_keywords`) bám sát từ khóa địa phương + loại hình + tên chỗ nghỉ.
- **Mô tả ngắn của từng Hạng phòng & Nguyên căn (`content` của `ohdidi_room_save` / `ohdidi_whole_save`):**
  - Dựa trực tiếp vào cơ cấu giường, diện tích, tầm nhìn và tiện nghi mà người dùng đã chọn cho phòng đó để viết đoạn mô tả súc tích, giàu thông tin (Lưu ý kỹ thuật: cột `content` của bảng `hosting_room` và `hosting_whole` trong DB có giới hạn `VARCHAR(255)`, vì vậy phần mô tả chi tiết từng phòng phải được đưa vào bài viết 300 dòng của `hosting.content`, còn trường `content` trong `room_save`/`whole_save` tóm tắt gọn dưới 250 ký tự).

### Nguyên tắc 6: Bảng Tổng Kết Cơ Cấu Phòng, Chốt Chuẩn Tên Phòng (`title`) & Khớp Tuyệt Đối Số Lượng Trước Khi Lưu DB
- **Tình huống kích hoạt:** Khi người dùng cung cấp thông tin chỗ nghỉ có nhiều phòng hoặc chia thành nhiều phân hạng (đơn, đôi, triple, gia đình, view vườn, ban công...).
- **Quy tắc bắt buộc:**
  1. **Tuyệt đối KHÔNG tự ý suy diễn tên phòng rồi âm thầm gọi tool `ohdidi_room_save` ngay.**
  2. **BẮT BUỘC lập một Bảng Tổng Kết (Markdown Table)** đối chiếu rõ ràng:
     | STT | Tên gốc trong mô tả của khách | Tên đề xuất hiển thị trên Web (SEO) | Loại phòng (`room_type_id`) | Số lượng (`quantity`) | Sức chứa (`maximum`) | Giá niêm yết (`price`) | Chính sách VAT | Cơ cấu Giường (`beds`) |
     |:---:|:---|:---|:---|:---:|:---:|:---:|:---:|:---|
     | 1 | Phòng đơn 1G lớn 4P + Ban công lớn | Phòng Đơn Ban Công Lớn View Rừng Thông | Phòng đơn (`9`) | 4 | 2 khách | 500.000đ | Đã gồm VAT (8%) | 1x Giường King (`7`) |
     | 2 | Phòng đôi 6P ban công lớn | Phòng Đôi Ban Công Lớn Panorama | Phòng đôi (`6`) | 6 | 4 khách | 700.000đ | Đã gồm VAT (8%) | 2x Giường Đôi (`4`) |
     | ... | ... | ... | ... | ... | ... | ... | ... | ... |
     | **TỔNG** | **Toàn bộ Chỗ nghỉ** | | | **30 phòng** | **50 khách** | | | |
  3. **Chốt chặn phê duyệt từ người dùng (User Approval Gate):**
     - Dừng lại hỏi người dùng xác nhận 2 điểm cốt lõi trước khi ghi DB:
       *"1. Tên các hạng phòng đề xuất hiển thị trên web Ohdidi như trên đã đúng ý bạn chưa, bạn có muốn đổi tên phòng nào không?*
       *2. Giá niêm yết và chính sách VAT (Đã gồm VAT / Chưa gồm VAT) cùng tổng cơ cấu **X phòng** đã khớp chính xác 100% với thực tế chỗ nghỉ chưa để mình tiến hành lưu vào hệ thống?"*
     - **Chỉ khi người dùng xác nhận OK (hoặc điều chỉnh tên phòng/số lượng/thuế xong)**, AI mới tiến hành chạy vòng lặp gọi `ohdidi_room_save`. Tuyệt đối không tự biên tự diễn lưu trước.

### Nguyên tắc 7: Nghiêm Cấm Tự Ý Đọc Mã Nguồn, Cơ Chế Mặc Định 10% Hoa Hồng & Bắt Buộc Hỏi Xác Nhận Giá
- **Quy tắc vàng về Giá của Ohdidi:**
  1. **Khi người dùng cung cấp giá:** AI **MẶC ĐỊNH ĐÓ LÀ GIÁ GỐC HOST NHẬN VỀ (`price_origin`)**.
  2. **Giá bán ra ngoài sàn (`price`):** Tự động tính = **Giá gốc + 10% hoa hồng sàn Ohdidi**:
     $$\text{price} = \text{round}(\text{price\_origin} \times 1.10)$$
     *(Ví dụ: Người dùng báo giá phòng 1.000.000 ₫ $\rightarrow$ Giá Host nhận: 1.000.000 ₫, Giá bán ngoài sàn: 1.100.000 ₫, Hoa hồng Ohdidi: 100.000 ₫).*
- ⚠️ **BẮT BUỘC HỎI RÕ NGƯỜI DÙNG XÁC NHẬN GIÁ TRƯỚC HOẶC NGAY SAU KHI LƯU:**
  - AI phải trình bày bảng phân tích rõ ràng:
    - **Giá thực nhận của Chủ nhà:** `{price_origin}` ₫
    - **Hoa hồng sàn Ohdidi (10%):** `{price - price_origin}` ₫
    - **Giá niêm yết hiển thị cho Khách đặt:** `{price}` ₫
  - Đặt câu hỏi xác nhận trực tiếp: *"Mức giá bán ngoài sàn và giá thực nhận của chủ nhà như trên đã đúng với mong muốn của bạn chưa?"*
- 🚫 **TUYỆT ĐỐI CẤM TỰ Ý ĐỌC SOURCE CODE BACKEND (`apps/app/...`):**
  - Khi đang thao tác nghiệp vụ qua MCP (tạo host, dựng chỗ nghỉ, tạo phòng, chỉnh giá cuối tuần, kiểm tra trạng thái...), AI **KHÔNG ĐƯỢC PHÉP** chạy các lệnh shell như `grep`, `cat`, `head`, `read_file` để soi mã nguồn PHP backend.
  - Người dùng là Host/Quản trị viên đang làm việc ở tầng nghiệp vụ; việc tự ý đọc code gây mất thời gian và tạo cảm giác thiếu chuyên nghiệp.
  - **Ngoại lệ duy nhất:** Chỉ được đọc mã nguồn khi tool MCP gặp lỗi sập hệ thống (HTTP 500 / Exception nghiêm trọng) hoặc khi người dùng có chỉ định rõ ràng yêu cầu sửa code logic backend.
- 💡 **Minh Bạch Cơ Chế Giá & Thuế VAT:**
  - Khi cấu hình hoặc kiểm tra giá phòng, AI phải giải thích rõ ràng từng cấu phần giá:
    - **Giá gốc ngày thường (`price`):** Áp dụng cho các đêm từ Thứ Hai đến Thứ Năm.
    - **Biểu giá cuối tuần (`weekend_prices`):** Áp dụng riêng cho Thứ Sáu, Thứ Bảy, Chủ Nhật (thường tăng theo tỷ lệ % hoặc mức cố định).
    - **Chính sách thuế VAT (`tax_included`):**
      - Nếu `tax_included = 1`: Giá nhập vào là **giá trọn gói** đã có thuế. Khách đặt thanh toán đúng số tiền đó.
      - Nếu `tax_included = 0`: Giá nhập vào là **giá Net**. Khi khách đặt phòng hoặc xuất hóa đơn, hệ thống sẽ **tự động cộng thêm 8% VAT** vào tổng hóa đơn.
    - **Phụ thu ngày lễ & Chính sách hoàn hủy:** Ghi rõ trong mục nội quy hoặc bài viết mô tả.
  - Khi hiển thị giá trên website khách xem (Frontend), hệ thống Ohdidi tự động tính toán dựa trên ngày khách chọn lưu trú và chính sách thuế phí của Host. AI cần chủ động giải thích rõ ràng công thức này nếu người dùng thắc mắc về con số hiển thị.

### Nguyên tắc 8: Quy Tắc Đêm Lưu Trú (Night-Stay Rule) & Chuẩn Hóa Lịch Đóng/Mở Phòng
- 🏨 **Quy Tắc Đêm Lưu Trú (Night-Stay Rule - Chuẩn Ngành Khách Sạn & OTA):**
  - Trong ngành lưu trú và du lịch, khi khách đặt phòng từ ngày `start_date` đến ngày `end_date` (check-out):
    - Khách nhận phòng từ **14:00 ngày `start_date`** và trả phòng trước **11:30 - 12:00 ngày `end_date`**.
    - Do đó, **các đêm bận thực tế cần khóa phòng chỉ tính từ `start_date` đến `end_date - 1 ngày`**.
    - Ngày `end_date` (ngày trả phòng) **TUYỆT ĐỐI KHÔNG ĐƯỢC KHÓA LỊCH**, vì từ 14:00 chiều ngày hôm đó phòng hoàn toàn có thể đón khách mới nhận phòng.
    - *Ví dụ:* Một booking có thời gian ghi là `2026-10-29` đến `2026-10-31` (2 đêm). AI **chỉ được đóng lịch 2 ngày:** `2026-10-29` và `2026-10-30`. Nếu đóng cả ngày `2026-10-31` là **SAI NGHIỆP VỤ NGHIÊM TRỌNG**, làm mất cơ hội đón khách mới của chủ nhà.
- ⏱️ **Rào Chắn Thời Gian & Quá Khứ:**
  - Tuyệt đối **không khóa các ngày đã trôi qua trong quá khứ** (`date < today`).
  - Chỉ lọc và đóng những đêm **từ ngày hôm nay trở đi** (`date >= today`).
- 📊 **Quy Trình Khóa Lịch Bắt Buộc:**
  1. Trích xuất danh sách đặt phòng hoặc ngày bận từ nguồn PMS/Sheets.
  2. Áp dụng công thức Night-Stay: với mỗi khoảng `[start, end]`, sinh dải ngày `[start, end - 1 ngày]`.
  3. Lọc bỏ các ngày $< \text{today}$, gom mảng ngày không trùng lặp (`dates: ["YYYY-MM-DD", ...]`).
  4. Lập **Bảng Thống Kê Số Đêm Bận** (gồm Tên phòng, Số đêm cần đóng, dải ngày chi tiết) trình bày rõ ràng.
  5. Gọi tool `ohdidi_calendar_availability_lock` truyền toàn bộ mảng `dates` một lần duy nhất cho mỗi phòng. Không gọi lắt nhắt từng ngày lẻ.

### Nguyên tắc 10: Cơ Chế Dry-Run & Bắt Buộc Hỏi Xác Nhận Đối Soát Khi Đổi Giá, Đóng/Mở Phòng & Xóa Dữ Liệu (User Confirmation Protocol)
- ⚠️ **RÀO CHẮN AN TOÀN TUYỆT ĐỐI (ZERO-UNAUTHORIZED-WRITE):**
  Các thao tác điều chỉnh giá, đóng/mở phòng, đổi trạng thái và xóa dữ liệu có thể ảnh hưởng trực tiếp đến doanh thu và vận hành của Chủ nhà. Hệ thống đã tích hợp cơ chế Dry-run bắt buộc trên 8 công cụ:
  1. `ohdidi_calendar_availability_lock` (Đóng/mở bán phòng theo lịch ngày)
  2. `ohdidi_calendar_daily_price` (Cập nhật lịch giá ngày / mùa)
  3. `ohdidi_calendar_weekend_price` (Cài đặt biểu giá cuối tuần)
  4. `ohdidi_status_toggle` (Bật/tắt trạng thái hiển thị hoạt động)
  5. `ohdidi_room_delete` (Xóa hạng phòng lẻ)
  6. `ohdidi_whole_delete` (Xóa nguyên căn)
  7. `ohdidi_hosting_delete` (Xóa chỗ nghỉ)
  8. `ohdidi_host_delete` (Xóa / Rollback đối tác Host)
- ⚙️ **Cơ Chế Hoạt Động (2 Pha Bắt Buộc):**
  - **Pha 1 — Dry-Run Xem Trước (Mặc định `confirm: false`):**
    - Khi AI gọi tool (không truyền `confirm` hoặc `confirm: false`), Tool sẽ **KHÔNG ghi vào Database**.
    - Backend truy vấn hiện trạng thực tế từ DB, tính toán bảng đối soát (Giá cũ vs Giá mới, Trạng thái cũ vs Trạng thái mới, Ràng buộc booking, Các ngày ảnh hưởng).
    - Trả về JSON chứa `dry_run: true`, `requires_confirmation: true` và markdown đối soát chi tiết.
    - **Nhiệm vụ bắt buộc của AI:** Trình bày bảng đối soát rõ ràng và hỏi người dùng: *"Dữ liệu thay đổi trên đã chuẩn chưa? Bạn có đồng ý cập nhật vào hệ thống không?"*.
  - **Pha 2 — Thực Thi Ghi DB (`confirm: true`):**
    - **CHỈ KHI người dùng xác nhận ĐỒNG Ý**, AI mới được phép gọi lại tool đó với tham số `"confirm": true` (hoặc `"dry_run": false`) để ghi chính thức vào Database.
    - Nếu người dùng yêu cầu chỉnh sửa hoặc hủy: AI dừng lại, dữ liệu Database vẫn được bảo toàn nguyên vẹn 100%.

---

## 📚 2. Từ Điển ID Số Nguyên Chuẩn Trong Database (AI Map Trực Tiếp)

### A. Loại hình Chỗ nghỉ (`type_id` / `type`) & Hình thức Thuê (`rental_type`)
- **`type_id`:**
  - `3`: Homestay (`homestay` - Mặc định)
  - `4`: Villa (`villa`)
  - `5`: Khách sạn (`hotel`)
  - `6`: Resort (`resort`)
- **`rental_type`:**
  - `whole`: Chỉ cho thuê nguyên căn.
  - `room`: Chỉ cho thuê theo từng hạng phòng lẻ.
  - `null`: Linh hoạt vừa cho thuê phòng lẻ vừa cho thuê nguyên căn.
- **`tag_type` (Thẻ phân loại chiến lược):**
  - `strategy`: Chỗ nghỉ Chiến lược (ưu tiên đẩy top).
  - `potential`: Chỗ nghỉ Tiềm năng.
  - `normal`: Chỗ nghỉ Bình thường (mặc định).

### B. Danh mục 15 Loại Phòng Chuẩn (`room_type_id` - Truyền Số Nguyên)
Khi gọi `ohdidi_room_save`, AI **chỉ truyền số nguyên `room_type_id`** theo bảng sau:
| `room_type_id` (int) | Tên Loại Phòng | Gợi ý khi người dùng mô tả |
|:--:|:---|:---|
| **`5`** | Phòng gia đình | Phòng family, gia đình |
| **`6`** | Phòng đôi | Phòng đôi, 1 giường đôi |
| **`7`** | Phòng Dorm | Phòng tập thể, giường tầng |
| **`8`** | Bungalow | Bungalow riêng biệt |
| **`9`** | Phòng đơn *(Mặc định)* | Phòng đơn, single |
| **`10`** | Phòng suite | Suite cao cấp |
| **`11`** | Studio | Căn hộ Studio |
| **`12`** | Phòng Twin | 2 giường đơn |
| **`13`** | Phòng Triple | Phòng 3 khách / 3 giường |
| **`14`** | Phòng Deluxe | Deluxe |
| **`15`** | Lều | Lều glamping, camping |
| **`17`** | Superior | Superior |
| **`20`** | Penthouse | Penthouse |
| **`22`** | Phòng Standard | Tiêu chuẩn |
| **`23`** | Phòng Double | Double |

### C. Danh mục 8 Loại Giường Chuẩn (`bed_id` trong `beds` - Truyền Số Nguyên)
> ⚠️ **Lưu ý:** Trong Database chỉ có các ID từ `3` đến `10` (không có ID 1 và 2). AI **bắt buộc truyền `bed_id` (int)**.

| `bed_id` (int) | Tên Chuẩn Trong DB | Gợi ý khi người dùng mô tả |
|:--:|:---|:---|
| **`3`** | Giường đơn | Giường đơn, single, 1m2 |
| **`4`** | Giường đôi | Giường đôi, double |
| **`5`** | Giường tầng | Giường tầng, bunk bed |
| **`6`** | Giường Sofa | Sofa bed |
| **`7`** | King size | Giường King, 1m8 |
| **`8`** | Queen size | Giường Queen, 1m6 |
| **`9`** | Nệm Futon | Nệm trải sàn, đệm phụ, futon |
| **`10`** | Super King size | Giường Super King, 2m |

- **Mẫu JSON chuẩn truyền `beds` và `amenities` trong `ohdidi_room_save` / `ohdidi_whole_save`:**
  ```json
  {
    "hosting_id": 6593,
    "title": "Phòng Deluxe Ban Công View Đồi Thông",
    "room_type_id": 14,
    "price": 950000,
    "quantity": 2,
    "maximum": 2,
    "area": 32,
    "content": "Phòng Deluxe 32m2 có ban công riêng ngắm trọn đồi thông, 1 giường King size, sofa bed và bồn tắm nằm thư giãn.",
    "beds": [
      {"bed_id": 7, "quantity": 1},
      {"bed_id": 6, "quantity": 1}
    ],
    "amenities": [1, 2, 8, 15, 22]
  }
  ```

### D. 9 Trường Quy Định Chỗ Nghỉ (`rules` trong `HostingRulesModel`)
Khi truyền object `rules` vào `ohdidi_hosting_create` hoặc `ohdidi_hosting_update`, AI điền đầy đủ các khóa sau:
```json
"rules": {
  "check_in": "14:00",
  "check_out": "12:00",
  "cancel": "Linh hoạt: Miễn phí hủy phòng trước 24 giờ so với giờ nhận phòng.",
  "cooking": "Cho phép nấu ăn cơ bản",
  "smoking": "Không hút thuốc trong phòng kín",
  "party": "Cho phép tổ chức tiệc BBQ ngoài trời đến 22:00",
  "pet": "Không mang theo thú cưng",
  "surcharge": "Phụ thu 150.000đ/khách phát sinh, trẻ em dưới 6 tuổi miễn phí",
  "payment": "Thanh toán 100% hoặc đặt cọc 50% khi giữ phòng"
}
```

### E. 5 Gói Combo Vibe + Tiện Ích Chỗ Nghỉ (Hosting Presets — AI Gợi Ý Nhanh)
Khi tạo hoặc cập nhật Chỗ nghỉ (`Hosting`), AI dùng bảng này để map thẳng ra mảng `vibes: int[]` và `amenities: int[]`:

| Gói Combo Preset | Vibe IDs (`vibes`) | Tiện Ích IDs (`amenities`) | Không gian phù hợp |
|:---|:---|:---|:---|
| **1. Đồi Núi Săn Mây / Chill Chữa Lành** | `[3, 10, 8, 9, 24, 27, 11]` *(View núi, Đồi thông, Cây xanh, Yên tĩnh, Sân vườn, Chill, Hoàng hôn)* | `[31, 30, 67, 40, 20, 24, 32]` *(Bếp BBQ, Bàn ngoài trời, Bàn ban công, Sân vườn, Đồ nấu ăn, Trà/cafe, Ấm đun)* | Đà Lạt, Sa Pa, Tam Đảo, Ba Vì, Măng Đen |
| **2. Villa Party / Hồ Bơi & Biển** | `[17, 2, 4, 14, 19, 26]` *(Hồ bơi, Gần biển, View biển, Nhóm bạn, BBQ, Chỗ đỗ xe)* | `[10, 76, 72, 31, 18, 30]` *(Hồ bơi, Karaoke, Bida, Bếp BBQ, Bãi đỗ xe ô tô, Bàn ăn ngoài trời)* | Vũng Tàu, Hồ Tràm, Phan Thiết, Đà Nẵng |
| **3. Căn Hộ / Homestay Trung Tâm** | `[1, 38, 35, 16, 13]` *(Gần trung tâm, Cozy, Hiện đại, Workation, Gia đình)* | `[2, 20, 33, 26, 1, 39, 55, 47, 48]` *(Wifi, Đồ nấu ăn, Máy giặt, Tủ lạnh, Tivi, Bàn ăn, Bàn ghế, Máy sấy, Bàn ủi)* | Căn hộ phố Hà Nội, Sài Gòn, phố cổ Hội An |
| **4. Lãng Mạn Cặp Đôi (Romantic)** | `[12, 28, 39, 42]` *(Cặp đôi, Lãng mạn, Hàn Quốc, Vintage)* | `[5, 29, 67, 23, 75, 77, 24]` *(Bồn tắm nằm, Ban công, Bàn ghế ban công, Máy chiếu, Mini bar, Welcome drink, Trà/cafe)* | Bungalow, Suite, Phòng áp mái |
| **5. Camping & Hoang Sơ Thiên Nhiên** | `[44, 42, 9, 8]` *(Camping, Ven hồ/rừng, Yên tĩnh, Cây xanh)* | `[31, 30, 35, 55, 73, 74]` *(Bếp BBQ, Ăn uống ngoài trời, Nước nóng, Bàn ghế cắm trại, Kayak, Xe đạp)* | Khu Glamping ven hồ, bãi cỏ hoang sơ |

### F. 5 Cụm Tiện Ích Phòng & Nguyên Căn Thường Có Sẵn (Room & Whole Presets)
Khi tạo Hạng phòng (`ohdidi_room_save`) hoặc Nguyên căn (`ohdidi_whole_save`), AI **BẮT BUỘC** tích hợp sẵn Gói Cơ Bản và cho người dùng tick chọn nhanh theo cụm:

| Mã Cụm | Tên Cụm Tiện Ích | Mảng ID Số Nguyên (`amenity_ids`) | Ghi chú vận hành |
|:---|:---|:---|:---|
| **`room_essentials`** | **Tiện Nghi Phòng Ngủ Cơ Bản** | `[2, 3, 35, 4, 50, 47, 54, 52, 64, 21]` | **MẶC ĐỊNH LUÔN CÓ:** Wifi (2), Điều hoà (3), Nước nóng (35), Vòi sen (4), Khăn tắm (50), Máy sấy tóc (47), Dầu gội/sữa tắm (54), Bàn chải đánh răng (52), Vệ sinh cá nhân (64), Nước đóng chai (21). |
| **`kitchen_essentials`** | **Cụm Bếp Nấu & Ăn Uống** | `[20, 26, 32, 39, 27, 78]` | Đồ nấu ăn cơ bản (20), Tủ lạnh (26), Ấm đun nước (32), Bàn ăn (39), Lò vi sóng (27), Máy rửa bát (78). |
| **`outdoor_bbq_garden`** | **Cụm Ngoài Trời & BBQ** | `[31, 30, 40, 29, 67]` | Bếp nướng BBQ than hoa (31), Bàn ăn ngoài trời (30), Sân vườn (40), Ban công (29), Bàn ghế ban công (67). |
| **`villa_entertainment`** | **Cụm Giải Trí Villa Cao Cấp** | `[10, 76, 72, 1, 33, 18]` | Hồ bơi (10), Dàn Karaoke (76), Bàn Bida (72), Smart Tivi (1), Máy giặt (33), Bãi đỗ xe ô tô (18). |
| **`luxury_relaxation`** | **Cụm Thư Giãn Sang Trọng** | `[5, 80, 23, 24, 60, 68]` | Bồn tắm nằm (5), Ghế massage (80), Máy chiếu phim (23), Trà/cafe (24), Áo choàng tắm (60), Két sắt (68). |

---

## 🔄 3. Quy Trình Thực Thi Chuẩn Theo Từng Nghiệp Vụ

### Nghiệp vụ 1: Onboarding hoặc Cập nhật Chủ nhà (Host)
1. **Phân tích Context & Kiểm tra tồn tại:** Đọc kỹ SĐT/Tên chủ nhà trong context người dùng gửi $\rightarrow$ Gọi `ohdidi_host_find(keyword: "<SĐT hoặc Tên>")`.
   - Nếu có kết quả gần đúng $\rightarrow$ dùng `ask_question` gợi ý ngay Host đó ở vị trí đầu tiên `(Recommended)` để người dùng xác nhận dùng lại hay tạo mới.
   - Nếu Host đã có hợp đồng: Luôn hiển thị đường dẫn tải trực tiếp **File PDF Hợp đồng** (`pdf_url`).
2. **Nếu tạo mới (`ohdidi_host_create`):**
   - Thu thập đủ: `name`, `phone` (bắt buộc), `email`, `address`, `host_type` (`household` hoặc `business`), `cooperation_status` (`partner` hoặc `partner_no_contract`), `settlement_type` (`per_booking`, `daily`, `weekly`, `monthly`), `tax_included` (`true`/`false`), `tax_rate` (mặc định `8.0`), `invoice_type` (`vat`, `sales`, `no_vat`, `none`).
   - ⚠️ **Chặn thiếu thông tin thanh toán:** Nếu context chưa có tài khoản ngân hàng, luôn hỏi trước người dùng xem có muốn nhập Tên ngân hàng, Số tài khoản, Chủ tài khoản ngay không.
   - Nếu có thông tin ngân hàng: gọi `ohdidi_bank_list(keyword: "...")` lấy `bank_id` (int), sau đó truyền `bank_id`, `bank_number`, `bank_holder_name`.
   - 📄 **Bắt buộc trả về File PDF Hợp đồng:** Tool `ohdidi_host_create` tự động sinh hợp đồng và xuất file PDF lưu trữ công khai. AI **bắt buộc phải hiển thị đường link tải file PDF này (`pdf_url`)** trong phản hồi cho người dùng.
3. **Nếu cập nhật (`ohdidi_host_update`):**
   - Truyền `host_id` và các trường cần sửa đổi (lưu ý `alias_name` tối đa 20 ký tự).

### Nghiệp vụ 2: Tạo Mới Chỗ Nghỉ Trọn Gói (`ohdidi_hosting_create`)
1. **Đọc Context, Xác định Host & Chuẩn hóa Địa chỉ GPS:**
   - Trích xuất toàn bộ thông tin đã có trong tin nhắn của người dùng.
   - Bóc tách link Google Maps (nếu có) + gọi `ohdidi_location_provinces` $\rightarrow$ `ohdidi_location_wards(province_code)` để lấy chính xác `province_code`, `ward_code`, `latitude`, `longitude`.
   - **Tách riêng `address`:** Chỉ giữ lại **Số nhà + Tên đường / Khu quy hoạch** (tuyệt đối bỏ phần Phường/Xã, Quận/Huyện, Tỉnh/Thành phố ra khỏi chuỗi `address`).
2. **Phỏng vấn Giá, Tiện Ích & Xác Nhận Cơ Chế 10% Hoa Hồng (`ask_question`):**
   - Khi hỏi hoặc nhận thông tin giá từ người dùng, làm rõ ngay: Giá người dùng đưa vào là **giá chủ nhà thực nhận**. Hệ thống Ohdidi tự động cộng thêm **10% hoa hồng sàn** để thành giá bán cho khách ngoài website.
   - Hỏi xác nhận rõ ràng: *"Giá bạn vừa đưa là [X] đ (Host nhận), Ohdidi sẽ niêm yết bán là [X + 10%] đ. Bạn có đồng ý với mức giá bán này không?"*
   - Gọi `ohdidi_hosting_amenities_list(type: "all")` trước.
   - Dựa trên loại hình & vị trí trong context, đề xuất sẵn các `vibes` và `amenities` phù hợp nhất qua `ask_question` (`is_multi_select: true`) cùng các thông tin còn thiếu (phân loại `tag_type`, giá, sức chứa, quy định, link video review `url_review`).
3. **Biên tập Bài viết Chuẩn SEO (~300 Dòng HTML) & Khởi tạo:**
   - Kết hợp toàn bộ dữ liệu từ Context + các lựa chọn Multi-Select của người dùng để viết bài `content` chuẩn SEO chuyên sâu khoảng **250 - 300 dòng HTML** (`<h2>`, `<h3>`, `<p>`, `<ul>`, `<li>`, `<strong>`), cùng `seo_title`, `seo_description`, `seo_keywords`.
   - Ánh xạ toàn bộ `vibes` và `amenities` sang mảng ID số nguyên (`int[]`).
   - Gọi `ohdidi_hosting_create` với dữ liệu đã chuẩn hóa 100%.
   - 🌐 **Bắt buộc trả về Link Client & Admin:** Khi tạo xong chỗ nghỉ, AI **bắt buộc cung cấp đầy đủ cả 2 đường dẫn**:
     - `client_url`: Link xem Chỗ nghỉ trực tiếp trên sàn ngoài Website khách xem (`https://ohdidi.vn/{type}/{slug}`).
     - `admin_url`: Link quản lý và duyệt Chỗ nghỉ trên hệ thống Admin Backend.
4. **Nạp Hình ảnh WebP Phía Client:**
   - Chạy `process-images.php` ở phía Client để tải ảnh Drive/ZIP, convert sang WebP/Base64 và gửi mảng `mcp_images` vào `ohdidi_hosting_upload_images`.
5. 🛡️ **BẮT BUỘC Health Check Ngay Sau Khi Tạo & Thiết Lập Xong (`ohdidi_hosting_health_check`):**
   - **Quy tắc sắt:** Ngay sau khi hoàn tất các bước tạo hosting, upload ảnh, thiết lập phòng/nguyên căn, AI **bắt buộc tự động gọi ngay** `ohdidi_hosting_health_check(hosting_id: <id>)`.
   - Báo cáo kết quả chấm điểm (Score/100, Level: `ready` / `needs_fix` / `blocked`) và danh sách lỗi (nếu có) kèm hướng khắc phục cho Admin.
   - Nếu có lỗi nghiêm trọng (`level: "blocked"` hoặc có `fail`), AI phải chủ động khắc phục hoặc xin ý kiến Admin trước khi kết thúc ca làm việc.

### Nghiệp vụ 3: Thiết lập Hạng Phòng (`Room`), Nguyên Căn (`Whole`) & Liên Kết
> ⚠️ **Quy tắc thứ tự bắt buộc:**
> - Khi tạo Chỗ nghỉ mới, `ohdidi_hosting_create` chỉ lưu bản ghi `HostingModel` (cùng Rules, Vibes, Amenities, Location).
> - Nếu chỗ nghỉ cho thuê Nguyên căn (`rental_type = "whole"`), AI tiếp tục gọi `ohdidi_whole_save` để khởi tạo chi tiết Nguyên căn.
> - Nếu chỗ nghỉ vừa có các phòng ngủ con vừa bán Nguyên căn (cần liên kết qua bảng `hosting_whole_room`), **BẮT BUỘC gọi `ohdidi_room_save` tạo các phòng lẻ trước** để nhận về `room_id`, sau đó mới gọi `ohdidi_whole_save` truyền mảng `rooms: [{"room_id": ..., "quantity": ...}]`.

> 🛋️ **QUY TRÌNH HỎI TIỆN ÍCH PHÒNG & NGUYÊN CĂN (ROOM & WHOLE PRESETS):**
> Khi hỏi tiện ích cho từng phòng lẻ hoặc nguyên căn, AI **KHÔNG** đưa ra danh sách dài làm rối người dùng, mà **BẮT BUỘC** dùng `ask_question` (`is_multi_select: true`) theo 5 cụm tiện ích chuẩn tại Mục 2.F:
> 1. `(Recommended) Tiện Nghi Phòng Ngủ Cơ Bản` *(Wifi, Điều hòa, Nước nóng, Vòi sen, Khăn tắm, Máy sấy, Dầu gội, Bàn chải, Nước uống)* $\rightarrow$ Mặc định luôn tick chọn sẵn!
> 2. `Cụm Bếp Nấu & Ăn Uống` *(Tủ lạnh, Bếp, Dụng cụ nấu, Ấm đun, Bàn ăn, Lò vi sóng)* $\rightarrow$ Ưu tiên chọn cho Nguyên căn & Căn hộ!
> 3. `Cụm Ngoài Trời & BBQ` *(Bếp BBQ than hoa, Bàn ăn ngoài trời, Sân vườn, Ban công)*.
> 4. `Cụm Giải Trí Villa Cao Cấp` *(Hồ bơi riêng, Karaoke, Bida, Smart TV, Máy giặt, Đỗ ô tô)*.
> 5. `Cụm Thư Giãn Sang Trọng` *(Bồn tắm nằm, Ghế massage, Máy chiếu, Trà/cafe, Áo choàng)*.
> Sau khi người dùng tick chọn các cụm, AI gom mảng ID số nguyên `amenities: int[]` và gọi tool.

1. **Tạo/Cập nhật Hạng phòng lẻ (`ohdidi_room_save`):**
   - Tạo mới: truyền `hosting_id` (không truyền `room_id`).
   - Cập nhật: truyền `room_id` (và `hosting_id`).
   - Cấu hình bằng ID chuẩn: `title`, `room_type_id` (int), `price`, `price_origin`, `quantity`, `maximum`, `maximum_adult`, `maximum_child`, `area`, `breakfast_included`, `content` (tóm tắt đầy đủ điểm nhấn của phòng từ thông tin người dùng chọn, $\le 250$ ký tự), `beds` (`[{"bed_id": int, "quantity": int}]`), `amenities` (`int[]`), `weekend_prices` (`{"friday": ..., "saturday": ..., "sunday": ...}`).
2. **Tạo/Cập nhật Nguyên căn (`ohdidi_whole_save`):**
   - Truyền `hosting_id`, `title`, `price`, `maximum`, `room_quantity`, `area`, `content` ($\le 250$ ký tự), `beds` (`[{"bed_id": int, "quantity": int}]`), `amenities` (`int[]`), `weekend_prices`, và mảng `rooms` (`[{"room_id": int, "quantity": int}]`).

### Nghiệp vụ 4: Quản trị Biểu giá Cuối tuần, Đóng/Mở Lịch & Xuất bản

> ⚠️ **LƯU Ý QUAN TRỌNG VỀ DRY-RUN & XÁC NHẬN (CONFIRMATION PROTOCOL):**
> Toàn bộ các công cụ trong Nghiệp vụ 4 (`ohdidi_calendar_daily_price`, `ohdidi_calendar_weekend_price`, `ohdidi_calendar_availability_lock`, `ohdidi_status_toggle`) đều **MẶC ĐỊNH CHẠY DRY-RUN (`confirm: false`)**.
> - **Lần gọi 1 (Dry-Run):** AI gọi tool như bình thường. Tool sẽ trả về bảng đối soát (dữ liệu cũ vs dữ liệu mới, chênh lệch giá, tổng số ngày, trạng thái).
> - **Chốt chặn hỏi người dùng:** AI **BẮT BUỘC** hiển thị bảng đối soát này cho người dùng và hỏi: *"Dữ liệu thay đổi trên đã chuẩn chưa? Bạn có đồng ý cập nhật vào hệ thống không?"*.
> - **Lần gọi 2 (Ghi DB):** CHỈ KHI người dùng xác nhận ĐỒNG Ý, AI mới gọi lại tool đó với tham số `"confirm": true` để ghi chính thức vào Database.

1. **Đặt đơn giá bán theo ngày hoặc dải ngày liên tục (`ohdidi_calendar_daily_price`):**
   - Hỗ trợ điền giá theo ngày đơn lẻ hoặc quét liên tục cả mùa / cả năm (tối đa 730 ngày).
   - Có thể truyền cả `price` (giá khách trả) và `price_origin` (giá Host nhận), HOẶC chỉ cần truyền `price_origin` + `commission_rate` (mặc định 10%):
   ```json
   {
     "type": "room",
     "reference_id": 15556,
     "date_from": "2027-01-01",
     "date_to": "2027-05-31",
     "price_origin": 1850000,
     "price": 2035000,
     "note": "Giá mùa thấp điểm T1-T5/2027 (Host nhận 1.850k, giá bán 2.035k)"
   }
   ```
   *(Sau khi nhận preview và người dùng xác nhận, gọi lại với `"confirm": true`)*

2. **Đặt biểu giá cuối tuần rời (`ohdidi_calendar_weekend_price`):**
   ```json
   {
     "type": "room",
     "reference_id": 15201,
     "friday_price": 1200000,
     "saturday_price": 1500000,
     "sunday_price": 1200000,
     "original_price": 1800000
   }
   ```
   *(Sau khi nhận preview và người dùng xác nhận, gọi lại với `"confirm": true`)*

3. **Đóng / Mở lịch bán phòng (`ohdidi_calendar_availability_lock`):**
   - Đóng phòng: `action: "lock"`, `dates: ["2026-11-15", "2026-11-16"]`, `quantity: 1`, `note: "Chủ nhà bảo trì"`.
   - Mở bán lại: `action: "unlock"`, `dates: ["2026-11-15", "2026-11-16"]`.
   *(Sau khi nhận preview và người dùng xác nhận, gọi lại với `"confirm": true`)*

4. **Kích hoạt Hiển thị / Ẩn nhanh (`ohdidi_status_toggle`):**
   - Chỗ nghỉ mới tạo luôn có `status = 0` (Nháp).
   - **Điều kiện tiên quyết mở bán:** Chỉ cho phép mở bán khi `ohdidi_hosting_health_check` đạt trạng thái `ready` (hoặc sau khi đã xử lý hết các lỗi `fail`).
   - Sau khi kiểm tra đạt chuẩn và người dùng xác nhận mở bán: gọi trước ở chế độ Dry-run, hiển thị trạng thái cũ ➔ mới, người dùng duyệt thì gọi với `"confirm": true`.

5. **Cấu hình & Đồng bộ Lịch iCal Hai Chiều (`ohdidi_calendar_ical_sync`):**
   - Hỗ trợ cả Hạng phòng lẻ (`room`) và Nguyên căn (`whole`).
   - Cung cấp link **Export URL** (`https://ohdidi.vn/ical/export/{token}.ics`) để chủ nhà đem sang gắn vào Airbnb/Booking/Agoda.
   - Nhận link **Import URL** từ các sàn OTA đem về Ohdidi và kích hoạt kéo lịch tự động (`sync_now: true`):
     ```json
     {
       "type": "room",
       "reference_id": 15201,
       "import_url": "https://www.airbnb.com/calendar/ical/12345678.ics?s=...",
       "ota_slug": "airbnb.com",
       "sync_now": true
     }
     ```

### Nghiệp vụ 5: Quét Nhanh & Đồng Bộ Lịch Đóng/Mở Phòng Từ Nguồn Ngoài (GoHost PMS & Google Sheets)

Khi người dùng cung cấp link lịch chia sẻ từ phần mềm quản lý phòng bên ngoài (đặc biệt là GoHost PMS) hoặc bảng tính Google Sheets, AI thực hiện quy trình đồng bộ chuẩn tốc độ cao:

#### 1. Đồng bộ siêu tốc từ GoHost PMS (`platform.gohost.vn`)
- **Tình huống:** Người dùng gửi link dạng `https://platform.gohost.vn/pms/share/{tenant_id}/calendar/{calendar_id}`.
- **RÀO CHẮN:** Tuyệt đối không cào thủ công bằng `curl` hay chạy lặp regex thô gây lãng phí tokens và mất thời gian.
- **Thực thi:** Chạy trực tiếp script CLI tối ưu đi kèm của skill (tự động xử lý CSRF, Livewire session, bóc tách FullCalendar events và tính sẵn đêm bận theo Night-Stay Rule):
  ```bash
  python3 ~/.gemini/config/skills/ohdidi-mcp/scripts/sync-gohost.py \
    --url="<LINK_GOHOST_CUA_NGUOI_DUNG>" \
    --months=12
  ```
- **Xử lý kết quả trả về từ Script:**
  1. JSON trả về có cấu trúc:
     ```json
     {
       "status": "success",
       "rooms": [
         {
           "id": "1b910712-...",
           "name": "Togo",
           "busy_nights": ["2026-10-31", "2026-11-01"],
           "busy_nights_count": 2,
           "pricing": {"2026-10-31": 1200000}
         }
       ]
     }
     ```
  2. Gọi `ohdidi_hosting_detail(hosting_id)` để lấy danh sách các hạng phòng trên Ohdidi (`rooms` / `wholes`).
  3. Ghép tên phòng từ GoHost với `room_id` trên Ohdidi (so khớp tên phòng không phân biệt hoa thường hoặc tiền tố/hậu tố).
  4. Lập bảng đối chiếu hiển thị cho người dùng:
     | STT | Tên phòng GoHost | Hạng phòng Ohdidi | Room ID | Số đêm bận (>= Hôm nay) | Chi tiết các đêm bận |
     |:---:|:---|:---|:---:|:---:|:---|
     | 1 | Togo | Phòng Togo (Đơn) | 15201 | 2 đêm | 2026-10-31, 2026-11-01 |
     | 2 | Wassily | Phòng Wassily | 15202 | 4 đêm | 2026-11-05... |
  5. Chạy vòng lặp gọi `ohdidi_calendar_availability_lock` cho từng phòng:
     ```json
     {
       "type": "room",
       "reference_id": 15201,
       "action": "lock",
       "dates": ["2026-10-31", "2026-11-01"],
       "note": "Đồng bộ từ GoHost PMS"
     }
     ```
  6. *(Nếu có biểu giá cuối tuần / giá ngày lễ từ PMS):* Kiểm tra các đêm Thứ Sáu / Thứ Bảy trong mảng `pricing` và cập nhật bằng `ohdidi_calendar_weekend_price` nếu người dùng yêu cầu.

#### 2. Đồng bộ từ Google Sheets Lịch Đặt Phòng
- **Tình huống:** Người dùng gửi link Google Sheets chia sẻ bảng quản lý đặt phòng (URL dạng `https://docs.google.com/spreadsheets/d/<SPREADSHEET_ID>/edit...`).
- ⚠️ **RÀO CHẮN BẮT BUỘC:** **LUÔN DÙNG SKILL `/gsheets` ĐỂ ĐỌC GOOGLE SHEETS**. Tuyệt đối không cào HTML, không dùng curl xuất CSV/TSV lậu hay đoán cấu trúc sheet khi đã có công cụ chuẩn của plugin `gsheets`.
- **Thực thi với `/gsheets`:**
  1. Trích xuất `SPREADSHEET_ID` nằm giữa `/d/` và `/edit` trong URL.
  2. Dùng lệnh CLI của skill gsheets để xem cấu trúc và các tab:
     ```bash
     gsheets inspect <SPREADSHEET_ID>
     ```
  3. Đọc dữ liệu vùng bảng tính theo sheet cần tra cứu:
     ```bash
     gsheets read <SPREADSHEET_ID> "'Tên Sheet'!A1:Z100"
     ```
  4. Bóc tách ma trận Tên phòng $\times$ Ngày tháng, nhận diện các ô đánh dấu bận (ô có tên khách, số điện thoại, tiền cọc, nguồn Airbnb/Booking hoặc ghi chú).
  5. Áp dụng nghiêm ngặt **Quy tắc Đêm lưu trú (Night-Stay Rule)**:
     - Khách ở từ ngày A đến ngày B: Chỉ khóa các ngày từ A đến B - 1 ngày.
     - Ngày trả phòng B bỏ trống cho khách mới đón nhận phòng từ 14:00.
     - Lọc bỏ các ngày trong quá khứ ($< \text{today}$).
  6. Lập bảng tổng kết số đêm cần khóa theo từng phòng và gọi `ohdidi_calendar_availability_lock`.

#### 3. Đồng bộ từ Ảnh chụp màn hình Lịch (Screenshot / Timeline Matrix Image)
- **Tình huống:** Người dùng gửi ảnh chụp màn hình bảng phân bổ phòng / timeline đặt phòng (ma trận trục dọc là Tên Căn/Villa/Phòng, trục ngang là Ngày Tháng).
- **Thực thi bằng Multimodal Vision:**
  1. **Bóc tách cấu trúc ma trận thị giác:**
     - Trục dọc (Y-axis): Danh sách tên cơ sở lưu trú / hạng phòng (ví dụ: *BQ Manor, The Country House, Saca Townhouse, Moliia Villa, U Maison...*).
     - Trục ngang (X-axis): Trục ngày tháng (Tháng 10, Tháng 11; ngày 1, 2, 3... 31).
  2. ⚠️ **Chốt chặn quy ước màu sắc (BẮT BUỘC HỎI XÁC NHẬN NẾU CHƯA RÕ):**
     - Các phần mềm PMS hoặc bảng tính tùy biến có thể quy ước khác nhau (ví dụ: Màu Xanh = Còn trống, Màu Trắng = Đã đặt; hoặc ngược lại Màu Xanh = Đã kín, Màu Trắng = Trống).
     - AI phải quan sát kỹ tooltip, chú thích (legend) trên ảnh. Nếu có chú thích rõ ràng (ví dụ: *"Lịch trống hiện tại"*), nêu rõ suy luận cho người dùng. Nếu chưa chắc chắn 100%, **bắt buộc dùng `ask_question` xác nhận quy ước màu** trước khi khóa phòng.
  3. **Áp dụng Quy tắc Đêm lưu trú (Night-Stay Rule) & Lọc ngày:**
     - Chỉ quét và lấy các ngày $\ge \text{today}$.
     - Bỏ qua các ngày đã qua trong quá khứ.
     - Gom dải ngày bận thành mảng `dates: ["YYYY-MM-DD", ...]`.
  4. **Lập Bảng Tổng Kết Đối Chiếu & Thực Thi:**
     - Đối chiếu tên Căn/Phòng trong ảnh với dữ liệu trên Ohdidi (`ohdidi_hosting_find` hoặc `ohdidi_hosting_detail`).
     - Hiển thị bảng tổng kết chi tiết từng căn kèm số đêm bận và dải ngày.
     - Gọi `ohdidi_calendar_availability_lock` để khóa phòng chính xác.


### Nghiệp vụ 6: Kiểm Tra Chỗ Nghỉ Đã Đạt Chuẩn Chưa (`ohdidi_hosting_health_check`)

1. Admin yêu cầu "kiểm tra chỗ nghỉ X" → gọi `ohdidi_hosting_find` lấy `hosting_id`, rồi `ohdidi_hosting_health_check(hosting_id)`. Muốn quét nhiều căn: `scope` = `recent` | `active` | `draft` (mặc định chỉ trả căn chưa đạt).
2. Tool CHỈ ĐỌC, trả `score`, `level` (`ready` / `needs_fix` / `blocked`) và `checks[]` mỗi lỗi kèm `fix_tool`. Trình bày bảng lỗi cho admin, nhóm theo `fail` (chặn) trước, `warn` sau.
3. **Đánh giá mềm bằng AI** dựa trên `ai_review` (chỉ khi kiểm tra 1 căn): `content` có thật sự ~300 dòng, đúng văn phong nghỉ dưỡng, bám thông tin chủ nhà đã gửi; SEO title/description/keywords có chuẩn; mô tả không sao chép giữa các căn. Nêu nhận xét riêng, tách khỏi điểm số của tool.
4. KHÔNG tự sửa. Đề xuất cách sửa theo `fix_tool` và chỉ thực hiện sau khi admin đồng ý.

---

## 📋 4. Bảng Tham Chiếu Nhanh 25 Công Cụ Ohdidi MCP

| STT | Tên Tool | Tham số bắt buộc (`required`) | Dữ liệu chuẩn AI phải gửi lên |
|:--:|:---|:---|:---|
| 1 | `ohdidi_bank_list` | *(Không)* | Truyền `keyword` (VD: `"Vietcombank"`) để lấy `bank_id` (int). |
| 2 | `ohdidi_host_find` | `keyword` | Luôn gọi trước khi tạo Host để tránh trùng SĐT/Email. |
| 3 | `ohdidi_host_create` | `name`, `phone` | Truyền `bank_id` (int), cấu hình VAT, hóa đơn, đối soát. |
| 4 | `ohdidi_host_update` | `host_id` | Cập nhật thông tin Host, thuế, đối soát và STK ngân hàng. |
| 5 | `ohdidi_host_delete` | `host_id` | **Mặc định Dry-run (`confirm: false`)**. Chỉ xóa được khi Host chưa có Chỗ nghỉ. Gửi `confirm: true` để xóa DB. |
| 6 | `ohdidi_location_provinces` | *(Không)* | Truyền `keyword` tên tỉnh/thành để lấy `province_code` (2 chữ số, VD `"68"`). |
| 7 | `ohdidi_location_wards` | `province_code` | Truyền `keyword` tên phường/xã để lấy `ward_code` (5 chữ số) và `latitude`, `longitude`. |
| 8 | `ohdidi_hosting_amenities_list`| *(Không)* | Lấy ID số nguyên của `vibes`, `amenities`, `room_types`, `beds`. |
| 9 | `ohdidi_hosting_find` | *(Không)* | Tìm theo `keyword` hoặc `host_id`. |
| 10 | `ohdidi_hosting_detail` | `hosting_id` | Lấy Full JSON chỗ nghỉ (Host, Rules, Vibes, Amenities, Rooms, Wholes). |
| 11 | `ohdidi_hosting_create` | `title`, `host_id` | Gửi `address` (CHỈ số nhà + đường), `province_code`, `ward_code`, `vibes: int[]`, `amenities: int[]`, HTML `content` (~300 dòng), SEO. |
| 12 | `ohdidi_hosting_update` | `hosting_id` | Gửi `address` (CHỈ số nhà + đường), `province_code`, `ward_code`, `vibes: int[]`, `amenities: int[]`. |
| 13 | `ohdidi_hosting_delete` | `hosting_id` | **Mặc định Dry-run (`confirm: false`)**. Chặn xóa nếu đã có Booking; gửi `confirm: true` để xóa DB. |
| 14 | `ohdidi_hosting_upload_images` | `hosting_id`, `images` | Gửi mảng ảnh `.webp` / Base64 đã convert từ `process-images.php` ở Client. |
| 15 | `ohdidi_hosting_upload_zip` | `hosting_id`, `zip_path` | Công cụ dự phòng khi file `.zip` đã nằm sẵn trên đĩa local của server. |
| 16 | `ohdidi_room_save` | `title` | Gửi `room_type_id` (int), `beds: [{"bed_id": int, "quantity": int}]`, `amenities: int[]`. |
| 17 | `ohdidi_room_delete` | `room_id` | **Mặc định Dry-run (`confirm: false`)**. Chặn xóa nếu có `BookingRoomModel`; gửi `confirm: true` để xóa DB. |
| 18 | `ohdidi_whole_save` | `hosting_id` | Gửi `beds: [{"bed_id": int, "quantity": int}]`, `amenities: int[]`, `rooms: [{"room_id": int, "quantity": int}]`. |
| 19 | `ohdidi_whole_delete` | `whole_id` | **Mặc định Dry-run (`confirm: false`)**. Chặn xóa nếu có `BookingModel`; gửi `confirm: true` để xóa DB. |
| 20 | `ohdidi_calendar_daily_price` | `type`, `reference_id`, `price` | **Mặc định Dry-run (`confirm: false`)**. Cập nhật giá ngày/mùa (`date_from`, `date_to` hoặc `dates: []`). Gửi `confirm: true` để ghi DB. |
| 21 | `ohdidi_calendar_weekend_price`| `type`, `reference_id` | **Mặc định Dry-run (`confirm: false`)**. `type`: `"room"`/`"whole"`. Truyền `friday_price`, `saturday_price`, `sunday_price`. Gửi `confirm: true` để ghi DB. |
| 22 | `ohdidi_calendar_availability_lock`| `type`, `reference_id`, `dates` | **Mặc định Dry-run (`confirm: false`)**. `action`: `"lock"` hoặc `"unlock"`. Gửi `confirm: true` để ghi DB. |
| 23 | `ohdidi_calendar_ical_sync` | `type`, `reference_id` | `type`: `"room"` hoặc `"whole"`. Cung cấp link Export Ohdidi (.ics) và lưu link Import từ Airbnb/Booking/Agoda. |
| 24 | `ohdidi_status_toggle` | `type`, `id` | **Mặc định Dry-run (`confirm: false`)**. `type`: `"hosting"`, `"room"`, `"whole"`, `"host"`. Gửi `confirm: true` để ghi DB. |
| 25 | `ohdidi_hosting_health_check` | `hosting_id` **hoặc** `scope` | CHỈ ĐỌC. Chấm điểm đạt chuẩn (ảnh WebP, địa chỉ, GPS, phòng/giá, SEO...). `scope`: `recent`/`active`/`draft` + `limit`, `only_issues`. |

---

## 🔄 5. Tự Động Cập Nhật & Đồng Bộ Skill Từ Git (`P7huan/ohdidi-mcp-skill`)

Skill này được quản lý tại GitHub Repository riêng: `git@github.com:P7huan/ohdidi-mcp-skill.git` (`https://github.com/P7huan/ohdidi-mcp-skill`).
- **Khi người dùng yêu cầu "cập nhật skill ohdidi-mcp" hoặc "kéo bản mới nhất của skill về":**
  Chạy lệnh sau:
  ```bash
  git -C ~/.gemini/config/skills/ohdidi-mcp pull --ff-only origin main
  ```
- **Khi người dùng chỉnh sửa `SKILL.md` hoặc `scripts/process-images.php` và yêu cầu "đẩy/push skill lên git":**
  Chạy lệnh sau:
  ```bash
  cd ~/.gemini/config/skills/ohdidi-mcp && git add -A && git commit -m "chore(skill): update ohdidi-mcp workflow" && git push origin main
  ```
- **Cài đặt trên máy mới:**
  ```bash
  git clone git@github.com:P7huan/ohdidi-mcp-skill.git ~/.gemini/config/skills/ohdidi-mcp
  ```
