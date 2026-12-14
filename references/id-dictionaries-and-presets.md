# Từ Điển ID Số Nguyên & Bộ Combo Presets Ohdidi

> Dùng kết hợp với tool live `ohdidi_hosting_amenities_list(type: "all")` khi tạo/cập nhật Chỗ nghỉ (`Hosting`), Hạng phòng (`Room`), Nguyên căn (`Whole`), hoặc `Villa`.

---

## 1. Loại hình Chỗ nghỉ (`type_id` / `type`), `rental_type`, `tag_type`

- **`type_id`:** `3` Homestay *(mặc định)* | `4` Villa | `5` Khách sạn (`hotel`) | `6` Resort
- **`rental_type`:** `"whole"` (Nguyên căn) | `"room"` (Phòng lẻ) | `null` (Linh hoạt cả phòng lẻ & nguyên căn)
- **`tag_type`:** `"strategy"` (Chiến lược) | `"potential"` (Tiềm năng) | `"normal"` (Bình thường - mặc định)

---

## 2. Danh mục 15 Loại Phòng Chuẩn (`room_type_id`: int)

| `room_type_id` | Tên Loại Phòng | Từ khóa mô tả thường gặp |
|:---:|:---|:---|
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

---

## 3. Danh mục 8 Loại Giường Chuẩn (`bed_id`: int)

> Không có ID `1` và `2` trong DB; chỉ dùng `3..10`.

| `bed_id` | Tên Chuẩn | Gợi ý mô tả |
|:---:|:---|:---|
| **`3`** | Giường đơn | Single, 1m2 |
| **`4`** | Giường đôi | Double, 1m4 |
| **`5`** | Giường tầng | Bunk bed |
| **`6`** | Giường Sofa | Sofa bed |
| **`7`** | King size | King, 1m8 |
| **`8`** | Queen size | Queen, 1m6 |
| **`9`** | Nệm Futon | Nệm trải sàn, đệm phụ |
| **`10`** | Super King size | Super King, 2m |

---

## 4. 9 Trường Quy Định Chỗ Nghỉ (`rules`)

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

---

## 5. 5 Gói Combo Preset Hosting (`vibes` + `amenities`)

> Luôn hỏi người dùng xác nhận qua `ask_question` (`is_multi_select: true`) trước khi lưu DB; đưa Combo khớp nhất với context lên đầu kèm `(Recommended)`.

| Gói Combo Preset | Vibe IDs (`vibes: int[]`) | Tiện Ích IDs (`amenities: int[]`) | Ngữ cảnh phù hợp |
|:---|:---|:---|:---|
| **1. Đồi Núi Săn Mây / Chill Chữa Lành** | `[3, 10, 8, 9, 24, 27, 11]` *(View núi, Đồi thông, Cây xanh, Yên tĩnh, Sân vườn, Chill, Hoàng hôn)* | `[31, 30, 67, 40, 20, 24, 32]` *(BBQ, Bàn ngoài trời, Bàn ban công, Sân vườn, Đồ nấu ăn, Trà/cafe, Ấm đun)* | Đà Lạt, Sa Pa, Tam Đảo, Ba Vì, Măng Đen |
| **2. Villa Party / Hồ Bơi & Biển** | `[17, 2, 4, 14, 19, 26]` *(Hồ bơi, Gần biển, View biển, Nhóm bạn, BBQ, Chỗ đỗ xe)* | `[10, 76, 72, 31, 18, 30]` *(Hồ bơi, Karaoke, Bida, BBQ, Đỗ ô tô, Bàn ngoài trời)* | Vũng Tàu, Hồ Tràm, Phan Thiết, Đà Nẵng |
| **3. Căn Hộ / Homestay Trung Tâm** | `[1, 38, 35, 16, 13]` *(Gần trung tâm, Cozy, Hiện đại, Workation, Gia đình)* | `[2, 20, 33, 26, 1, 39, 55, 47, 48]` *(Wifi, Bếp, Máy giặt, Tủ lạnh, Tivi, Bàn ăn, Bàn ghế, Máy sấy, Bàn ủi)* | Hà Nội, TP.HCM, Hội An |
| **4. Lãng Mạn Cặp Đôi (Romantic)** | `[12, 28, 39, 42]` *(Cặp đôi, Lãng mạn, Hàn Quốc, Vintage)* | `[5, 29, 67, 23, 75, 77, 24]` *(Bồn tắm, Ban công, Bàn ban công, Máy chiếu, Mini bar, Welcome drink, Trà/cafe)* | Bungalow, Suite, Phòng áp mái |
| **5. Camping & Hoang Sơ Thiên Nhiên** | `[44, 42, 9, 8]` *(Camping, Ven hồ/rừng, Yên tĩnh, Cây xanh)* | `[31, 30, 35, 55, 73, 74]` *(BBQ, Ăn ngoài trời, Nước nóng, Ghế cắm trại, Kayak, Xe đạp)* | Khu Glamping ven hồ |

---

## 6. 5 Cụm Tiện Ích Phòng & Nguyên Căn (`amenities: int[]`)

> Khi hỏi tiện ích từng phòng/nguyên căn, dùng `ask_question` (`is_multi_select: true`), mặc định tích sẵn `room_essentials`.

| Mã Cụm | Tên Cụm Tiện Ích | Mảng ID (`int[]`) | Chi tiết |
|:---|:---|:---|:---|
| **`room_essentials`** | **Cơ Bản (Mặc định luôn có)** | `[2, 3, 35, 4, 50, 47, 54, 52, 64, 21]` | Wifi, Điều hòa, Nước nóng, Vòi sen, Khăn tắm, Máy sấy, Dầu gội/sữa tắm, Bàn chải, Vệ sinh cá nhân, Nước uống |
| **`kitchen_essentials`** | **Bếp Nấu & Ăn Uống** | `[20, 26, 32, 39, 27, 78]` | Đồ nấu ăn, Tủ lạnh, Ấm đun, Bàn ăn, Lò vi sóng, Máy rửa bát |
| **`outdoor_bbq_garden`** | **Ngoài Trời & BBQ** | `[31, 30, 40, 29, 67]` | Bếp BBQ than hoa, Bàn ngoài trời, Sân vườn, Ban công, Bàn ghế ban công |
| **`villa_entertainment`** | **Giải Trí Villa Cao Cấp** | `[10, 76, 72, 1, 33, 18]` | Hồ bơi, Karaoke, Bida, Smart TV, Máy giặt, Chỗ đỗ ô tô |
| **`luxury_relaxation`** | **Thư Giãn Sang Trọng** | `[5, 80, 23, 24, 60, 68]` | Bồn tắm nằm, Ghế massage, Máy chiếu, Trà/cafe, Áo choàng tắm, Két sắt |
