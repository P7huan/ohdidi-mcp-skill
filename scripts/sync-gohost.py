#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Sync GoHost PMS Calendar & Pricing Parser for Ohdidi MCP
Tự động cào và bóc tách lịch bận, biểu giá ngày thường / cuối tuần từ link chia sẻ GoHost PMS.
"""

import sys
import os
import argparse
import urllib.request
import json
import re
import http.cookiejar
import html
from datetime import datetime, timedelta

def parse_gohost_calendar(url, months_ahead=12, start_date_str=None):
    if not url or "platform.gohost.vn/pms/share/" not in url:
        raise ValueError("URL chia sẻ GoHost không hợp lệ. Format: https://platform.gohost.vn/pms/share/{tenant_id}/calendar/{calendar_id}")

    today_date = datetime.now().date()
    if start_date_str:
        try:
            today_date = datetime.strptime(start_date_str, "%Y-%m-%d").date()
        except Exception:
            pass

    today_str = today_date.strftime("%Y-%m-%d")
    end_date = today_date + timedelta(days=months_ahead * 30)
    end_date_str = end_date.strftime("%Y-%m-%d")

    # 1. Trích xuất Tenant ID từ URL
    tenant_match = re.search(r'/pms/share/([a-f0-9-]+)/calendar/', url)
    tenant_id = tenant_match.group(1) if tenant_match else None

    # 2. Khởi tạo phiên HTTP có lưu trữ Cookie
    cj = http.cookiejar.CookieJar()
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
    user_agent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'

    req = urllib.request.Request(url, headers={'User-Agent': user_agent})
    try:
        res = opener.open(req)
        html_doc = res.read().decode('utf-8')
    except Exception as e:
        raise RuntimeError(f"Không thể truy cập link GoHost: {e}")

    # 3. Lấy CSRF Token
    csrf_match = re.search(r'csrf-token"\s+content="([^"]+)"', html_doc)
    if not csrf_match:
        csrf_match = re.search(r'name="_token"\s+value="([^"]+)"', html_doc)
    csrf_token = csrf_match.group(1) if csrf_match else ""

    # 4. Tìm các Livewire Snapshots
    calendar_snapshot = None
    search_snapshot = None

    for s in re.findall(r'wire:snapshot="([^"]+)"', html_doc):
        decoded = html.unescape(s)
        if 'public-calendar-widget' in decoded or 'filament-fullcalendar' in decoded:
            calendar_snapshot = decoded
        elif 'find-available-rooms-widget' in decoded or 'find-available' in decoded:
            search_snapshot = decoded

    if not calendar_snapshot:
        raise RuntimeError("Không tìm thấy component Calendar trên trang GoHost này.")

    livewire_endpoint = 'https://platform.gohost.vn/pms/livewire/update'

    def call_livewire(snapshot, method_name, params):
        payload = {
            '_token': csrf_token,
            'components': [
                {
                    'snapshot': snapshot,
                    'updates': {},
                    'calls': [
                        {
                            'path': '',
                            'method': method_name,
                            'params': params
                        }
                    ]
                }
            ]
        }
        data_bytes = json.dumps(payload).encode('utf-8')
        headers = {
            'User-Agent': user_agent,
            'Content-Type': 'application/json',
            'X-Livewire': 'true',
            'X-CSRF-TOKEN': csrf_token,
            'Referer': url,
            'Accept': 'text/html, application/xhtml+xml'
        }
        if tenant_id:
            headers['X-Tenant'] = tenant_id

        up_req = urllib.request.Request(livewire_endpoint, data=data_bytes, headers=headers)
        up_res = opener.open(up_req)
        raw_res = up_res.read().decode('utf-8')
        res_json = json.loads(raw_res)
        return res_json['components'][0]['effects']['returns']

    # 5. Lấy danh sách Resources (Phòng)
    resources = []
    try:
        ret = call_livewire(calendar_snapshot, 'fetchResources', [])
        if ret and len(ret) > 0 and isinstance(ret[0], list):
            resources = ret[0]
    except Exception as e:
        sys.stderr.write(f"Warning fetchResources: {e}\n")

    room_dict = {}
    for r in resources:
        r_id = str(r.get('id', ''))
        r_title = str(r.get('title', '')).strip()
        room_dict[r_id] = {
            'resource_id': r_id,
            'room_name': r_title,
            'busy_nights': [],
            'busy_ranges': [],
            'pricing': {
                'weekday': 0,
                'friday': 0,
                'saturday': 0,
                'sunday': 0
            }
        }

    # 6. Lấy danh sách Events (Lịch bận)
    events = []
    try:
        start_iso = f"{today_str}T00:00:00+07:00"
        end_iso = f"{end_date_str}T23:59:59+07:00"
        ret = call_livewire(calendar_snapshot, 'fetchEvents', [{'start': start_iso, 'end': end_iso, 'timezone': 'Asia/Ho_Chi_Minh'}])
        if ret and len(ret) > 0 and isinstance(ret[0], list):
            events = ret[0]
    except Exception as e:
        sys.stderr.write(f"Warning fetchEvents: {e}\n")

    # 7. Tính toán Đêm lưu trú (Night-Stay Rule: Start <= night < End)
    for e in events:
        rids = e.get('resourceIds', [])
        start_s = e.get('start', '')[:10]
        end_s = e.get('end', '')[:10]
        if not start_s or not end_s:
            continue

        try:
            s_d = datetime.strptime(start_s, "%Y-%m-%d").date()
            e_d = datetime.strptime(end_s, "%Y-%m-%d").date()
        except Exception:
            continue

        # Quy tắc đêm lưu trú chuẩn: khách trả phòng ngày e_d lúc trưa -> đêm bận kết thúc ở e_d - 1 ngày
        cur = s_d
        nights = []
        while cur < e_d:
            n_str = cur.strftime("%Y-%m-%d")
            if n_str >= today_str:
                nights.append(n_str)
            cur += timedelta(days=1)
        
        # Nếu start == end (sự kiện 1 ngày)
        if not nights and s_d == e_d and s_d.strftime("%Y-%m-%d") >= today_str:
            nights.append(s_d.strftime("%Y-%m-%d"))

        for rid in rids:
            rid_str = str(rid)
            if rid_str in room_dict:
                room_dict[rid_str]['busy_nights'].extend(nights)
                room_dict[rid_str]['busy_ranges'].append({
                    'start': start_s,
                    'end': end_s,
                    'nights_count': len(nights)
                })

    # Dọn dẹp và sắp xếp mảng đêm bận
    for rid, rdata in room_dict.items():
        rdata['busy_nights'] = sorted(list(set(rdata['busy_nights'])))

    # 8. Bóc tách biểu giá mẫu (Ngày thường, Thứ 6, Thứ 7, Chủ Nhật) nếu có widget search
    if search_snapshot:
        # Tìm 1 tuần gần nhất để lấy giá mẫu
        next_week = today_date + timedelta(days=7)
        # Tìm Thứ 4 (ngày thường), Thứ 6, Thứ 7, Chủ Nhật
        days_to_test = {}
        for d_offset in range(14):
            test_d = next_week + timedelta(days=d_offset)
            weekday_idx = test_d.weekday() # 0: T2, 4: T6, 5: T7, 6: CN
            if weekday_idx == 2 and 'weekday' not in days_to_test: # Thứ 4
                days_to_test['weekday'] = test_d
            elif weekday_idx == 4 and 'friday' not in days_to_test: # Thứ 6
                days_to_test['friday'] = test_d
            elif weekday_idx == 5 and 'saturday' not in days_to_test: # Thứ 7
                days_to_test['saturday'] = test_d
            elif weekday_idx == 6 and 'sunday' not in days_to_test: # Chủ Nhật
                days_to_test['sunday'] = test_d

        for price_key, d_start in days_to_test.items():
            d_end = d_start + timedelta(days=1)
            try:
                ret = call_livewire(search_snapshot, 'search', [d_start.strftime("%Y-%m-%d"), '14:00', d_end.strftime("%Y-%m-%d"), '11:30'])
                if ret and len(ret) > 0 and isinstance(ret[0], list):
                    for room_res in ret[0]:
                        room_name = str(room_res.get('name', '')).strip()
                        price_val = float(room_res.get('total_amount', 0))
                        # Ghép theo tên phòng
                        for rid, rdata in room_dict.items():
                            if rdata['room_name'].lower() == room_name.lower():
                                rdata['pricing'][price_key] = price_val
            except Exception as e:
                pass

    return {
        'status': 'success',
        'url': url,
        'tenant_id': tenant_id,
        'scanned_from': today_str,
        'scanned_to': end_date_str,
        'total_rooms': len(room_dict),
        'rooms': list(room_dict.values())
    }

def main():
    parser = argparse.ArgumentParser(description="GoHost PMS Calendar & Pricing Parser")
    parser.add_argument("--url", required=True, help="URL share GoHost")
    parser.add_argument("--months", type=int, default=12, help="Số tháng cần quét (mặc định: 12)")
    parser.add_argument("--start-date", default=None, help="Ngày bắt đầu quét (YYYY-MM-DD, mặc định: hôm nay)")

    args = parser.parse_args()

    try:
        data = parse_gohost_calendar(args.url, args.months, args.start_date)
        print(json.dumps(data, ensure_ascii=False, indent=2))
    except Exception as e:
        sys.stderr.write(f"Error: {e}\n")
        print(json.dumps({'status': 'error', 'message': str(e)}, ensure_ascii=False))
        sys.exit(1)

if __name__ == '__main__':
    main()
