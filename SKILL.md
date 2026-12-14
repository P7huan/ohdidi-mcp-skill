---
name: ohdidi-mcp
description: Cẩm nang điều phối 28 công cụ Admin Ohdidi MCP (Host, Hosting, Room, Room Unit, Whole, Villa, Location GPS, WebP Image Optimizer, Calendar & Pricing, iCal OTA Sync, Health Check). Bắt buộc kích hoạt khi tạo mới, cập nhật, tra cứu hoặc quản trị dữ liệu trên hệ thống Ohdidi qua MCP.
---

# Ohdidi Admin MCP — Quy Chuẩn Vận Hành (28 Tools)

> **Kiến trúc bắt buộc ("AI Chuẩn Hóa 100% $\rightarrow$ Backend Thuần Ghi DB"):**
> Client AI tự phân giải `province_code`, `ward_code`, tọa độ GPS, ID số nguyên (`type_id`, `room_type_id`, `bed_id`, `vibes`, `amenities`) và convert ảnh sang `.webp`/Base64 trước khi gọi MCP.

Khi cần chi tiết bảng ID/Presets, hướng dẫn viết SEO 300 dòng, hoặc đồng bộ lịch ngoài, đọc thêm:
- [Từ điển ID & Presets](references/id-dictionaries-and-presets.md)
- [Hướng dẫn SEO & HTML Content](references/seo-content-guide.md)
- [Đồng bộ GoHost / Sheets / Ảnh lịch](references/external-calendar-sync.md)

---

## 1. Mười Nguyên Tắc Bất Di Bất Dịch

1. **Context-First Interview:** Bóc tách toàn bộ tin nhắn/ghi chú/bảng giá/link Maps/Drive trước khi hỏi. **Không hỏi lại** những gì người dùng đã cung cấp. Gọi trước `ohdidi_host_find`, `ohdidi_hosting_find`, `ohdidi_location_provinces`, `ohdidi_location_wards`, `ohdidi_hosting_amenities_list`; dùng `ask_question` gợi ý phương án khớp nhất lên đầu kèm `(Recommended)`.
2. **Người Dùng Chọn Mới Lưu (Vibe & Amenities):** Không tự ý đoán lưu `vibes` và `amenities`. Luôn đóng gói thành Preset Combo (cho Hosting) hoặc 5 Cụm tiện ích (cho Room/Whole) để người dùng tick chọn qua `ask_question(is_multi_select: true)`. Xem ID tại `references/id-dictionaries-and-presets.md`.
3. **Chuẩn Hóa Địa Chỉ (`address` CHỈ Số Nhà + Đường) & Chốt Thông Tin Nhạy Cảm:**
   - Web tự ghép `address + ", " + ward_name + ", " + province_name`. Vì vậy `address` **CHỈ** chứa số nhà + tên đường/khu quy hoạch/thôn (**CẤM** lặp Phường/Quận/Tỉnh).
   - Link Google Maps rút gọn $\rightarrow$ dùng `curl -sIL <url>` giải mã tọa độ `@lat,lng`.
   - **Host:** Luôn hỏi thông tin ngân hàng thụ hưởng (map `bank_id` qua `ohdidi_bank_list`) và **chính sách VAT (`tax_included` true/false)** trước khi gọi `ohdidi_host_create` (chỉ tạo khi có STK hoặc xác nhận bỏ qua).
   - **Xóa dữ liệu:** Luôn xác nhận lại ID + Tên trước khi confirm xóa.
4. **Xử Lý Ảnh WebP 100% Phía Client:**
   - Chạy `php ~/.gemini/config/skills/ohdidi-mcp/scripts/process-images.php --source="<DRIVE_HOAC_ZIP>" --base64=1 --quality=82 --max-width=1920 --batch-size=10` (hỗ trợ trực tiếp thư mục & file/ZIP Google Drive công khai không cần `gdown`, file ZIP/thư mục cục bộ trên macOS & Windows; hỗ trợ `--offset` / `--limit`).
   - Gửi `mcp_images` (Base64 `data:image/webp;base64,...`, $\le 5\text{MB}$/ảnh) theo từng đợt 5–10 ảnh từ `batch_01.json`, `batch_02.json`... lên `ohdidi_hosting_upload_images` (`append: false` ở đợt 1 để set cover, `append: true` ở các đợt sau). Backend **từ chối** ảnh không phải `RIFF…WEBP`, link Google Drive, hoặc đường dẫn máy cá nhân (`webp_files`, `C:\...`, `/Users/...`, `/tmp/...`) và **CẤM** dùng `ohdidi_hosting_upload_zip` cho file ZIP trên máy cá nhân hoặc link Drive.
5. **Bài Viết SEO ~300 Dòng HTML & Meta SEO:** Viết `hosting.content` 250–300 dòng HTML giàu cảm hứng dựa trên dữ liệu thật + đủ 3 trường `seo_title`, `seo_description` ($\le 160$ ký tự), `seo_keywords`. Trường `content` của Room/Whole giới hạn DB `VARCHAR(255)` ($\le 250$ ký tự text thuần). Chi tiết tại `references/seo-content-guide.md`.
6. **Bảng Tổng Kết Phòng & Chốt Duyệt Trước Khi Lưu:** Khi chỗ nghỉ có nhiều hạng phòng/gói Villa, lập bảng Markdown đối chiếu (Tên gốc | Tên đề xuất SEO | Loại phòng | SL | Sức chứa | Giá niêm yết | VAT | Giường) và chờ người dùng xác nhận trước khi gọi vòng lặp `ohdidi_room_save` / `ohdidi_villa_save`.
7. **Quy Tắc Giá Mặc Định 10% Hoa Hồng & Cấm Tự Ý Đọc Source Backend:**
   - Giá người dùng báo mặc định là **giá gốc Host nhận (`price_origin`)** $\rightarrow$ Giá bán ngoài sàn $\text{price} = \text{round}(\text{price\_origin} \times 1.10)$. Luôn hiển thị bảng Giá Host nhận / Hoa hồng 10% / Giá bán sàn để xác nhận.
   - **CẤM** chạy `grep`/`cat`/`read_file` vào `apps/app/...` khi đang thao tác nghiệp vụ MCP (chỉ đọc code khi tool MCP trả lỗi hệ thống 500 hoặc người dùng yêu cầu sửa code).
8. **Night-Stay Rule (Khóa Lịch):** Booking `[start, end]` chỉ khóa các đêm `[start, end - 1 ngày]` và lọc bỏ ngày `< today`. Xem chi tiết tại `references/external-calendar-sync.md`.
9. **Zero-Defect Gate (`ohdidi_hosting_health_check`):** Sau khi tạo mới hoặc sửa quy mô lớn, **BẮT BUỘC** gọi `ohdidi_hosting_health_check(hosting_id)` ở bước cuối trước khi báo hoàn thành. Chỉ được phép bật mở bán (`ohdidi_status_toggle`) khi đạt `ready` (hoặc đã xử lý hết lỗi `fail`).
10. **Cơ Chế Dry-Run (Pha 1 Preview $\rightarrow$ Pha 2 `confirm: true`):** Áp dụng mặc định trên **9 công cụ nhạy cảm**: `ohdidi_calendar_availability_lock`, `ohdidi_calendar_daily_price`, `ohdidi_calendar_weekend_price`, `ohdidi_status_toggle`, `ohdidi_room_delete`, `ohdidi_whole_delete`, `ohdidi_villa_delete`, `ohdidi_hosting_delete`, `ohdidi_host_delete`. Luôn trình bày bảng đối soát cho người dùng duyệt trước khi gọi lại với `"confirm": true`.

---

## 2. Quy Trình Nghiệp Vụ Chuẩn

### A. Onboarding / Cập nhật Chủ nhà (`Host`)
1. Gọi `ohdidi_host_find(keyword)` tránh trùng SĐT/Email; nếu có kết quả gần đúng, đề xuất dùng lại qua `ask_question`.
2. Nếu tạo mới: thu thập định danh, `host_type` (`household`/`business`), `cooperation_status` (`partner`/`partner_no_contract`), `settlement_type`, **VAT (`tax_included`, `tax_rate`, `invoice_type`)**, và ngân hàng (`ohdidi_bank_list` $\rightarrow$ `bank_id`, `bank_number`, `bank_holder_name`).
3. Gọi `ohdidi_host_create` và **luôn trả về link `pdf_url`** của hợp đồng nháp (không lộ mật khẩu raw nếu không cần thiết).

### B. Dựng Mới Chỗ Nghỉ Trọn Gói (`Hosting`)
1. Xác định Host + Chuẩn hóa `province_code` (2 số) / `ward_code` (5 số) / GPS + tách `address` (chỉ số nhà + đường).
2. Gọi `ohdidi_hosting_amenities_list(type: "all")` $\rightarrow$ `ask_question` chốt Combo Vibe/Amenities, giá (làm rõ Host nhận vs Giá sàn +10%), sức chứa, `tag_type`, `rules`, `url_review`.
3. Biên tập bài SEO ~300 dòng HTML $\rightarrow$ gọi `ohdidi_hosting_create` (trả đủ `client_url` và `admin_url`).
4. Nạp ảnh WebP qua `process-images.php` $\rightarrow$ `ohdidi_hosting_upload_images`.
5. **Thứ tự cấu hình đơn vị bán:**
   - **Phòng lẻ (`room`):** Duyệt bảng phòng $\rightarrow$ `ohdidi_room_save` $\rightarrow$ (nếu có số phòng cụ thể như P101, P102) gọi `ohdidi_room_unit_save`.
   - **Vừa Phòng lẻ vừa Nguyên căn (`rental_type = null`):** Bắt buộc tạo các phòng lẻ trước bằng `ohdidi_room_save` lấy `room_id`, rồi mới gọi `ohdidi_whole_save` truyền `rooms: [{"room_id": ..., "quantity": ...}]`.
   - **Villa (`villa`):** Gọi `ohdidi_villa_save` truyền `items[]` theo từng gói số phòng ngủ (`num_bedrooms`, `num_livingrooms`, `num_bathrooms`, `num_adult`, `price_origin`/`price`).
6. Chạy `ohdidi_hosting_health_check(hosting_id)` $\rightarrow$ xử lý lỗi $\rightarrow$ xuất bản qua `ohdidi_status_toggle(type: "hosting", id, status: 1)` (Dry-Run $\rightarrow$ Confirm). *(Lưu ý: `ohdidi_hosting_update` không cho đổi `status`)*.

### C. Cấu hình Giá, Lịch & iCal (`room` | `whole` | `villa`)
- **Giá ngày/mùa:** `ohdidi_calendar_daily_price` (truyền `price_origin` + `commission_rate` hoặc `price`, hỗ trợ `date_from`/`date_to` tối đa 730 ngày hoặc `dates[]`). Dry-Run $\rightarrow$ `confirm: true`.
- **Giá cuối tuần:** `ohdidi_calendar_weekend_price` — dùng **`friday_price_origin` / `saturday_price_origin` / `sunday_price_origin`** (giá Host nhận, tự +10%) HOẶC **`friday_price` / `saturday_price` / `sunday_price`** (giá bán thu khách, không tự nhân thêm). **Không dùng `original_price`**. Dry-Run $\rightarrow$ `confirm: true`.
  ```json
  {
    "type": "room",
    "reference_id": 15201,
    "friday_price_origin": 1100000,
    "saturday_price_origin": 1350000,
    "sunday_price_origin": 1100000,
    "commission_rate": 10
  }
  ```
- **Khóa/Mở lịch:** `ohdidi_calendar_availability_lock` (`action: "lock"` | `"unlock"`, `type`: `room` | `whole` | `villa`). Dry-Run $\rightarrow$ `confirm: true`.
- **iCal OTA Sync:** `ohdidi_calendar_ical_sync` (`type`: `room` | `whole` | `villa`, `import_url` HTTPS public hợp lệ, trả về `export_url`).

---

## 3. Danh Mục 28 Công Cụ Admin MCP

| Nhóm | Tool Name | Required | Ghi chú vận hành |
|:---|:---|:---|:---|
| **Host & Bank** | `ohdidi_bank_list` | — | Tra `bank_id` (int) theo `keyword` |
| | `ohdidi_host_find` | `keyword` | Luôn gọi trước khi tạo Host |
| | `ohdidi_host_create` | `name`, `phone` | Trả về `pdf_url` & `admin_url` |
| | `ohdidi_host_update` | `host_id` | Cập nhật thuế, đối soát, ngân hàng (`alias_name` $\le 20$ ký tự) |
| | `ohdidi_host_delete` | `host_id` | **Dry-Run**. Chặn nếu Host còn chỗ nghỉ |
| **Location & Meta** | `ohdidi_location_provinces` | — | Mã tỉnh 2 chữ số (chuẩn 34 tỉnh V2) |
| | `ohdidi_location_wards` | `province_code` | Mã phường 5 chữ số + GPS |
| | `ohdidi_hosting_amenities_list` | — | Lấy ID `vibes`, `amenities`, `room_types`, `beds` |
| **Hosting** | `ohdidi_hosting_find` | — | Tìm theo `keyword` / `host_id` |
| | `ohdidi_hosting_detail` | `hosting_id` | Full JSON phòng, nguyên căn, rules, host |
| | `ohdidi_hosting_create` | `title`, `host_id` | `address` chỉ số nhà+đường, HTML ~300 dòng, SEO |
| | `ohdidi_hosting_update` | `hosting_id` | Không đổi `status` tại tool này |
| | `ohdidi_hosting_delete` | `hosting_id` | **Dry-Run**. Chặn nếu đã có Booking |
| | `ohdidi_hosting_upload_images` | `hosting_id`, `images` | Chỉ nhận WebP Base64 (`data:image/webp;base64,...`, gửi 5–10 ảnh/đợt, $\le 5\text{MB}$/ảnh) hoặc `/uploads/.../*.webp` trên server |
| | `ohdidi_hosting_upload_zip` | `hosting_id`, `zip_path` | Chỉ dùng cho ZIP ĐÃ CÓ SẴN trong `public/uploads/` trên server (KHÔNG truyền Drive/file máy cá nhân) |
| | `ohdidi_hosting_health_check` | `hosting_id` \| `scope` | Chỉ đọc, chấm điểm `ready`/`needs_fix`/`blocked` |
| **Room / Whole / Villa** | `ohdidi_room_save` | `title` | Hạng phòng lẻ (`room_type_id`, `beds`, `amenities`) |
| | `ohdidi_room_delete` | `room_id` | **Dry-Run**. Chặn nếu có `BookingRoomModel` |
| | `ohdidi_room_unit_save` | `room_id`, `units` | Lưu danh sách phòng vật lý con (P101, P102...) |
| | `ohdidi_whole_save` | `hosting_id` | Nguyên căn + liên kết `rooms[]` |
| | `ohdidi_whole_delete` | `whole_id` | **Dry-Run**. Chặn nếu có `BookingModel` |
| | `ohdidi_villa_save` | `title` | Lưu Villa + các gói số phòng ngủ `items[]` |
| | `ohdidi_villa_delete` | `villa_id` | **Dry-Run**. Chặn nếu có `BookingVillaModel` |
| **Calendar & Status** | `ohdidi_calendar_daily_price` | `type`, `reference_id` | **Dry-Run**. `type`: `room`\|`whole`\|`villa` |
| | `ohdidi_calendar_weekend_price` | `type`, `reference_id` | **Dry-Run**. Dùng `*_price_origin` / `*_price` |
| | `ohdidi_calendar_availability_lock` | `type`, `reference_id`, `dates` | **Dry-Run**. `action`: `lock`\|`unlock` |
| | `ohdidi_calendar_ical_sync` | `type`, `reference_id` | `import_url` public http/https (chặn SSRF) |
| | `ohdidi_status_toggle` | `type`, `id` | **Dry-Run**. `type`: `hosting`\|`room`\|`whole`\|`villa`\|`host` |

---

## 4. Đồng Bộ Skill Từ Git (`P7huan/ohdidi-mcp-skill`)

- Kéo bản mới nhất: `git -C ~/.gemini/config/skills/ohdidi-mcp pull --ff-only origin main`
- Đẩy thay đổi skill (chỉ stage đích danh các file đã sửa, không dùng `git add -A`):
  ```bash
  git -C ~/.gemini/config/skills/ohdidi-mcp add SKILL.md references/ scripts/ && \
  git -C ~/.gemini/config/skills/ohdidi-mcp commit -m "chore(skill): update ohdidi-mcp workflow" && \
  git -C ~/.gemini/config/skills/ohdidi-mcp push origin main
  ```
