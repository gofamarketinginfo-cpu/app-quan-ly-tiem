<?php
/**
 * Hồ sơ từng lần khách đến (v1.4.0): bệnh án + đơn thuốc (phòng khám), hồ sơ liệu trình (spa),
 * phiếu sửa xe theo biển số (sửa xe), công thức màu / uốn (tóc).
 * Mỗi ngành khai báo các ô cần ghi; dữ liệu lưu dạng JSON trong visit_records.data.
 */

const RECORD_TYPES = [
    'clinic' => [
        'word' => 'Bệnh án', 'new' => 'Ghi bệnh án', 'print' => 'ĐƠN THUỐC',
        'fields' => [
            ['bp', 'Huyết áp', 'text', 'VD: 120/80'],
            ['temp', 'Nhiệt độ (°C)', 'text', 'VD: 37'],
            ['weight', 'Cân nặng (kg)', 'text', ''],
            ['symptom', 'Triệu chứng / lý do khám', 'textarea', ''],
            ['diagnosis', 'Chẩn đoán', 'textarea', ''],
            ['advice', 'Lời dặn', 'textarea', 'VD: Uống nhiều nước, kiêng đồ cay'],
        ],
        'items' => ['Đơn thuốc', ['Tên thuốc', 'Số lượng', 'Cách dùng'], ['Paracetamol 500mg', '10 viên', 'Sáng 1 viên, tối 1 viên sau ăn']],
        'photos' => 'Ảnh phim / kết quả xét nghiệm',
        'next' => 'Hẹn tái khám',
    ],
    'spa' => [
        'word' => 'Hồ sơ liệu trình', 'new' => 'Ghi hồ sơ', 'print' => 'HỒ SƠ LIỆU TRÌNH',
        'fields' => [
            ['skin', 'Tình trạng da / vùng điều trị', 'textarea', 'VD: Da dầu, mụn ẩn vùng trán'],
            ['service', 'Dịch vụ đã làm', 'text', 'VD: Chăm sóc da chuyên sâu buổi 3/10'],
            ['product', 'Sản phẩm / máy đã dùng', 'text', ''],
            ['reaction', 'Phản ứng sau khi làm', 'text', 'VD: Hơi đỏ, hết sau 1 giờ'],
            ['advice', 'Dặn khách chăm sóc tại nhà', 'textarea', ''],
        ],
        'photos' => 'Ảnh trước / sau',
        'next' => 'Hẹn buổi sau',
    ],
    'vehicles' => [
        'word' => 'Phiếu sửa xe', 'new' => 'Lập phiếu sửa', 'print' => 'PHIẾU SỬA CHỮA',
        'ref' => ['Biển số xe', 'VD: 59X1-234.56'],
        'fields' => [
            ['model', 'Loại xe', 'text', 'VD: Honda Vision 2022'],
            ['odo', 'Số km (ODO)', 'text', 'VD: 12500'],
            ['issue', 'Khách báo tình trạng', 'textarea', ''],
            ['work', 'Kiểm tra / việc đã làm', 'textarea', ''],
            ['next_km', 'Bảo dưỡng tiếp ở km', 'text', 'VD: 14500'],
        ],
        'items' => ['Phụ tùng thay', ['Phụ tùng', 'SL', 'Ghi chú'], ['Nhớt Motul 0,8L', '1', '']],
        'photos' => 'Ảnh xe',
        'next' => 'Hẹn bảo dưỡng lần sau',
    ],
    'hair' => [
        'word' => 'Công thức tóc', 'new' => 'Ghi công thức', 'print' => 'CÔNG THỨC TÓC',
        'fields' => [
            ['service', 'Dịch vụ', 'text', 'VD: Nhuộm phủ bạc, uốn setting'],
            ['hair', 'Tình trạng tóc', 'text', 'VD: Tóc yếu, đã tẩy 1 lần'],
            ['formula', 'Công thức thuốc', 'textarea', 'VD: 7.1 (30g) + 8.0 (30g) + oxy 6% tỉ lệ 1:1,5'],
            ['time', 'Thời gian ủ / hấp', 'text', 'VD: 35 phút'],
            ['note2', 'Lưu ý lần sau', 'textarea', ''],
        ],
        'photos' => 'Ảnh trước / sau',
        'next' => 'Hẹn lần sau',
    ],
];

const RECORD_MAX_PHOTOS = 4;
const RECORD_MAX_ITEMS = 30;

function record_type(?array $shop = null): ?array
{
    $shop = $shop ?? current_shop();
    return RECORD_TYPES[industry_key($shop['industry'] ?? '')] ?? null;
}

function has_records(?array $shop = null): bool
{
    return record_type($shop) !== null;
}

/** Ai được xem hồ sơ khách (bệnh án, liệu trình...): chủ tiệm, hoặc nhân viên được chủ tiệm cho phép. */
function can_view_records(?array $u = null): bool
{
    $u = $u ?? current_user();
    if (!$u) {
        return false;
    }
    return $u['role'] === 'owner' || !empty($u['can_view_records']);
}

function record_data(array $r): array
{
    $d = json_decode((string)$r['data'], true);
    return is_array($d) ? $d : [];
}

function record_items(array $r): array
{
    $d = json_decode((string)$r['items'], true);
    return is_array($d) ? $d : [];
}

function record_photos(array $r): array
{
    $d = json_decode((string)$r['photos'], true);
    return is_array($d) ? array_values(array_filter($d, 'is_string')) : [];
}

/** Chuẩn hóa biển số để tìm: bỏ khoảng trắng, dấu chấm, gạch; viết hoa. */
function plate_key(string $p): string
{
    return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $p));
}

/** Một dòng tóm tắt cho danh sách. */
function record_summary(array $r, array $type): string
{
    $d = record_data($r);
    $parts = [];
    foreach ($type['fields'] as [$k, $label, $kind]) {
        if (!empty($d[$k]) && in_array($k, ['diagnosis', 'symptom', 'service', 'work', 'issue', 'formula', 'skin'], true)) {
            $parts[] = $d[$k];
        }
        if (count($parts) >= 2) {
            break;
        }
    }
    $s = implode(' · ', $parts);
    return mb_strlen($s) > 140 ? mb_substr($s, 0, 140) . '…' : $s;
}

/** Hồ sơ của 1 khách, mới nhất trước. */
function customer_records(int $sid, int $cid, int $limit = 50): array
{
    return q('SELECT * FROM visit_records WHERE shop_id = ? AND customer_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . (int)$limit, [$sid, $cid])->fetchAll();
}

/** Khách có hẹn quay lại (tái khám / bảo dưỡng) trong $days ngày tới, kể cả quá hẹn 7 ngày. */
function records_due(int $sid, int $days = 3): array
{
    return q(
        "SELECT r.*, c.name cname, c.phone cphone FROM visit_records r JOIN customers c ON c.id = r.customer_id
         WHERE r.shop_id = ? AND r.next_date IS NOT NULL AND r.next_done = 0
           AND r.next_date BETWEEN CURDATE() - INTERVAL 7 DAY AND CURDATE() + INTERVAL ? DAY
         ORDER BY r.next_date, r.id",
        [$sid, $days]
    )->fetchAll();
}

/** Lưu tối đa RECORD_MAX_PHOTOS ảnh từ ô <input type=file name="photos[]" multiple>. Trả [paths, lỗi]. */
function record_save_photos(int $sid, int $room): array
{
    $saved = [];
    $err = null;
    $f = $_FILES['photos'] ?? null;
    if (!$f || !is_array($f['name'])) {
        return [$saved, $err];
    }
    foreach ($f['name'] as $i => $name) {
        if (count($saved) >= $room) {
            $err = 'Mỗi hồ sơ lưu tối đa ' . RECORD_MAX_PHOTOS . ' ảnh.';
            break;
        }
        [$rel, $e] = save_upload([
            'name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i],
            'error' => $f['error'][$i], 'size' => $f['size'][$i],
        ], $sid);
        if ($rel) {
            $saved[] = $rel;
        } elseif ($e) {
            $err = $e;
        }
    }
    return [$saved, $err];
}
