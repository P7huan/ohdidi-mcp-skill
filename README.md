# Ohdidi MCP Agent Skill (`ohdidi-mcp`)

Bộ kỹ năng điều phối toàn diện **22 công cụ Ohdidi MCP** (Host, Hosting, Room, Whole, Location GPS, Pure Client-side WebP Image Optimizer, Calendar & Pricing) dành cho AI Coding Agent (Antigravity / Claude / Cursor / Gemini CLI).

---

## 🚀 1. Cài đặt lần đầu (cho máy mới hoặc thành viên khác)

Chạy lệnh sau để kéo trực tiếp từ GitHub về thư mục cấu hình Skills của Agent:

```bash
git clone git@github.com:P7huan/ohdidi-mcp-skill.git ~/.gemini/config/skills/ohdidi-mcp
```

*(Hoặc nếu dùng `npx skills` CLI):*
```bash
npx skills add P7huan/ohdidi-mcp-skill -g -y
```

---

## 🔄 2. Tự động cập nhật phiên bản mới nhất

Khi có bản cập nhật mới trên Git, chỉ cần bảo Agent *"Cập nhật skill ohdidi-mcp"* hoặc chạy:

```bash
git -C ~/.gemini/config/skills/ohdidi-mcp pull --ff-only origin main
```

---

## 📦 3. Cấu trúc thư mục

- [`SKILL.md`](./SKILL.md): Quy chuẩn vận hành 22 MCP Tools, 5 nguyên tắc rào chắn tương tác (`ask_question`, multi-select, xác nhận GPS/Thuế), từ điển ID số nguyên chuẩn trong Database (`type_id`, `room_type_id`, `bed_id`, `vibes`, `amenities`).
- [`scripts/process-images.php`](./scripts/process-images.php): Công cụ CLI thuần Client-side giúp tải ảnh từ Google Drive / giải nén `.zip`, tự động resize $\le 1920\text{px}$ và chuyển đổi sang định dạng `.webp` (quality 82%) kèm chuỗi Base64 để gửi lên `ohdidi_hosting_upload_images`.
