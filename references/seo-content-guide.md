# Chuẩn Biên Tập Bài Viết SEO & Mô Tả Phòng Ohdidi

---

## 1. Bài Viết Chi Tiết Chỗ Nghỉ (`hosting.content` — `LONGTEXT`)

Tổng hợp **100% thông tin thực tế** từ context người dùng + `vibes`, `amenities`, cơ cấu phòng/villa, vị trí GPS, `rules` đã chốt để viết bài **250–300 dòng HTML mạch lạc** (dùng `<h2>`, `<h3>`, `<p>`, `<ul>`, `<li>`, `<strong>`, `<em>`).

### Khung Cấu Trúc 6 Phần Bắt Buộc
1. **Mở bài & Cảm hứng điểm đến (`<p>`, `<strong>`):** Khắc họa không gian, khí hậu, vị trí đắc địa (đường, khoảng cách tới điểm tham quan) và cảm xúc nghỉ dưỡng từ `vibes` đã chọn.
2. **Kiến trúc & Không gian tổng thể (`<h2>`, `<p>`, `<ul>`, `<li>`):** Phong cách thiết kế, diện tích (`area`), sức chứa (`qnt_guest`), số phòng (`qnt_room`), tầm nhìn.
3. **Chi tiết Hạng phòng / Nguyên căn / Villa (`<h2>`, `<h3>`, `<ul>`, `<li>`):** Mô tả từng hạng phòng/gói phòng ngủ Villa, cơ cấu giường, phòng tắm khép kín, ban công, tiện nghi riêng.
4. **Hệ thống Tiện ích & Trải nghiệm Signature (`<h2>`, `<h3>`, `<ul>`, `<li>`):** Lồng ghép đầy đủ các tiện ích (`amenities`) người dùng đã chọn (hồ bơi, BBQ, bếp nấu, karaoke, bãi đỗ xe, bồn tắm...).
5. **Gợi ý Lịch trình & Đối tượng phù hợp (`<h2>`, `<p>`, `<ul>`, `<li>`):** Gợi ý trải nghiệm sáng – chiều – tối cho gia đình, nhóm bạn, cặp đôi hoặc đoàn công ty.
6. **Quy định Lưu trú & Lời kết (`<h2>`, `<ul>`, `<li>`, `<p>`):** Tóm tắt check-in/check-out, nội quy nấu nướng/tiệc/thú cưng, phụ thu (`rules`) và lời mời đặt phòng trên Ohdidi.

---

## 2. Bộ 3 Trường Meta SEO (Bắt Buộc Sinh Đủ)

- **`seo_title`:** Chứa `[Tên chỗ nghỉ] - [Loại hình] [Địa danh] | Ohdidi` ($\le 60\text{–}70$ ký tự).
- **`seo_description`:** Hấp dẫn, tóm tắt sức chứa + tiện ích signature + vị trí ($\le 160$ ký tự).
- **`seo_keywords`:** Từ khóa địa phương + loại hình + tên chỗ nghỉ cách nhau dấu phẩy.

---

## 3. Mô Tả Ngắn Cho Phòng & Nguyên Căn (`VARCHAR(255)`)

- Trường `content` trong `ohdidi_room_save` và `ohdidi_whole_save` bị giới hạn **tối đa 255 ký tự** trong DB.
- Viết tóm tắt súc tích **$\le 250$ ký tự văn bản thuần** (diện tích, view, giường chính, điểm nhấn tiện nghi). Mọi mô tả dài đưa vào `hosting.content`.
