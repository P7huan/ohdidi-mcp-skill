# Quy Trình Đồng Bộ Lịch Từ Nguồn Ngoài (GoHost PMS, Google Sheets, Ảnh Timeline)

> **Quy Tắc Đêm Lưu Trú (Night-Stay Rule — Bắt Buộc):**
> - Booking từ `start_date` $\rightarrow$ `end_date` (check-out): **chỉ khóa `[start_date, end_date - 1 ngày]`**.
> - **Tuyệt đối KHÔNG khóa `end_date`** (ngày trả phòng từ 14:00 chiều vẫn đón khách mới).
> - **Rào chắn quá khứ:** Chỉ lọc và khóa những đêm $\ge \text{today}$.
> - **Cơ chế Dry-Run:** Luôn trình bày bảng thống kê đối chiếu trước, chỉ gọi `ohdidi_calendar_availability_lock` với `confirm: true` sau khi Admin duyệt.

---

## 1. GoHost PMS (`platform.gohost.vn`)

- URL dạng `https://platform.gohost.vn/pms/share/{tenant_id}/calendar/{calendar_id}`.
- Không cào thủ công bằng `curl`. Chạy script CLI đi kèm skill:
  ```bash
  python3 ~/.gemini/config/skills/ohdidi-mcp/scripts/sync-gohost.py \
    --url="<LINK_GOHOST>" \
    --months=12
  ```
- Quy trình:
  1. Đọc JSON output (`rooms[].id`, `name`, `busy_nights`, `pricing`).
  2. Gọi `ohdidi_hosting_detail(hosting_id)` lấy danh sách phòng/nguyên căn/villa trên Ohdidi và map tên $\leftrightarrow$ ID.
  3. Lập bảng đối chiếu (Tên PMS | Hạng phòng Ohdidi | Reference ID | Số đêm bận $\ge \text{today}$ | Dải ngày).
  4. Gọi `ohdidi_calendar_availability_lock(type, reference_id, action: "lock", dates: [...])` (Dry-Run trước $\rightarrow$ Admin duyệt $\rightarrow$ `confirm: true`).
  5. Nếu cần đồng bộ giá cuối tuần từ `pricing`, dùng `ohdidi_calendar_weekend_price` với `*_price_origin` / `*_price`.

---

## 2. Google Sheets Lịch Đặt Phòng

- **Luôn dùng CLI/Skill `/gsheets`** (không cào HTML hay curl CSV lậu):
  1. Lấy `SPREADSHEET_ID` giữa `/d/` và `/edit`.
  2. `gsheets inspect <SPREADSHEET_ID>` và `gsheets read <SPREADSHEET_ID> "'Tên Sheet'!A1:Z100"`.
  3. Bóc tách ma trận Phòng $\times$ Ngày, nhận diện ô bận (tên khách/SĐT/cọc/OTA).
  4. Áp dụng Night-Stay Rule + lọc $\ge \text{today}$, lập bảng đối chiếu $\rightarrow$ Dry-Run `ohdidi_calendar_availability_lock`.

---

## 3. Ảnh Chụp Màn Hình Lịch (Timeline Matrix Vision)

1. Bóc tách trục Y (tên căn/phòng) và trục X (ngày tháng).
2. Kiểm tra chú thích màu (legend). Nếu quy ước màu (Trống vs Đã kín) chưa chắc chắn 100%, **bắt buộc dùng `ask_question` xác nhận** trước khi khóa phòng.
3. Lọc ngày $\ge \text{today}$, áp dụng Night-Stay Rule, đối chiếu với `ohdidi_hosting_find`/`ohdidi_hosting_detail`, lập bảng thống kê $\rightarrow$ Dry-Run `ohdidi_calendar_availability_lock`.
