<?php

// Thu muc goc cua website (chua index.php)
define('ROOT', dirname(__DIR__, 2));

require_once __DIR__ . '/../co_so_du_lieu/ketnoi.php';

// ========================================
// 1. CAC HAM DUNG CHUNG
// ========================================

function url($path = '')
{
    return BASE_URL . ltrim($path, '/');
}

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function money($value)
{
    return number_format(
        (float) $value, 0, ',', '.'
    ) . ' ₫';
}

function discount($price, $oldPrice)
{
    if (!$oldPrice || $oldPrice <= $price) {
        return 0;
    }

    return round(
        ($oldPrice - $price) / $oldPrice * 100
    );
}

function productImage($filename)
{
    $filename = basename((string) $filename);

    if ($filename !== '' &&
        is_file(ROOT . '/frontend/images/' . $filename)) {

        return url(
            'frontend/images/' . rawurlencode($filename)
        );
    }

    return null;
}

// ========================================
// 2. SESSION VA XAC THUC NGUOI DUNG
// ========================================

if (!defined('QLBANHANG_NO_SESSION') &&
    PHP_SAPI !== 'cli' &&
    session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_strict_mode', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_URL,
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax'
    ]);

    session_start();
}

// Chuyen huong trang
function redirect($path = '')
{
    header('Location: ' . url($path));
    exit;
}

// Tao ma CSRF
function csrfToken()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

// Kiem tra CSRF
function verifyCsrf()
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $token
        )) {

        abortPage(403, 'Yêu cầu không hợp lệ.');
    }
}

// Lay thong tin nguoi dung hien tai
function currentUser()
{
    global $conn;

    $id = (int) ($_SESSION['user_id'] ?? 0);

    if ($id <= 0) {
        return null;
    }

    $stmt = $conn->prepare(
        "SELECT id, fullname, email,
                phone, address, role, status, password
         FROM users
         WHERE id = ? AND status = 1"
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    $user = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['password_mark']);
        return null;
    }

    // Doi mat khau thi cac phien dang nhap cu het hieu luc
    $mark = substr(hash('sha256', $user['password']), 0, 20);

    unset($user['password']);

    if (($_SESSION['password_mark'] ?? $mark) !== $mark) {
        unset($_SESSION['user_id'], $_SESSION['password_mark']);
        return null;
    }

    $_SESSION['password_mark'] = $mark;

    return $user;
}

function isLoggedIn()
{
    return currentUser() !== null;
}

function requireLogin()
{
    $user = currentUser();

    if (!$user) {

        // Nho trang dang xem de quay lai sau khi dang nhap
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        }

        abortPage(401, 'Vui lòng đăng nhập để tiếp tục.');
    }

    return $user;
}

// Ai duoc mua hang: khach hang, va nguoi ban (van la khach cua cac shop khac)
function canShop($user)
{
    return $user && in_array($user['role'], ['customer', 'seller'], true);
}

// $role: mot vai tro hoac danh sach vai tro duoc phep.
// Trang danh cho khach hang thi nguoi ban cung vao duoc, khong co chieu nguoc lai.
function requireRole($role)
{
    $user = requireLogin();
    $roles = (array) $role;

    if (!in_array($user['role'], $roles, true) &&
        !(in_array('customer', $roles, true) && canShop($user))) {
        abortPage(403, 'Bạn không có quyền truy cập trang này.');
    }

    return $user;
}

function redirectByRole($role)
{
    switch ($role) {

        case 'admin':
            redirect('frontend/admin/index.php');
            break;

        case 'seller':
            redirect('frontend/seller/index.php');
            break;

        default:
            redirect('index.php');
    }
}

// ========================================
// 3. XU LY FORM VA THONG BAO
// ========================================

function postText($name)
{
    $value = $_POST[$name] ?? '';

    return is_string($value)
        ? trim($value)
        : '';
}

function managerFlash($message)
{
    $_SESSION['manager_message'] = $message;
}

function getManagerFlash()
{
    $message = $_SESSION['manager_message'] ?? '';

    unset($_SESSION['manager_message']);

    return $message;
}

// ========================================
// 4. TAI HINH ANH SAN PHAM
// ========================================

function uploadProductImage($file)
{
    if (!$file ||
        ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) {

        return null;
    }

    if (($file['error'] ?? null) !== UPLOAD_ERR_OK) {
        throw new DomainException(
            'Tải hình ảnh thất bại.'
        );
    }

    if (!is_string($file['tmp_name'] ?? null) ||
        !is_uploaded_file($file['tmp_name'])) {

        throw new DomainException(
            'File tải lên không hợp lệ.'
        );
    }

    if (filesize($file['tmp_name']) > 5 * 1024 * 1024) {
        throw new DomainException(
            'Ảnh không được lớn hơn 5 MB.'
        );
    }

    $info = @getimagesize($file['tmp_name']);

    $allowed = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp'
    ];

    if (!$info || !isset($allowed[$info[2]])) {
        throw new DomainException(
            'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.'
        );
    }

    if ($info[0] > 6000 || $info[1] > 6000) {
        throw new DomainException(
            'Kích thước ảnh quá lớn.'
        );
    }

    $mimeTypes = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    if ($finfo->file($file['tmp_name']) !==
        $mimeTypes[$info[2]]) {

        throw new DomainException(
            'Định dạng nội dung ảnh không hợp lệ.'
        );
    }

    $filename = 'product_'
        . bin2hex(random_bytes(12))
        . '.'
        . $allowed[$info[2]];

    $destination = ROOT
        . '/frontend/images/'
        . $filename;

    if (!move_uploaded_file(
        $file['tmp_name'],
        $destination
    )) {
        throw new DomainException(
            'Không thể lưu hình ảnh.'
        );
    }

    return $filename;
}

// ========================================
// 5. GIO HANG VA SAN PHAM YEU THICH
// ========================================

function cartCount($userId)
{
    global $conn;

    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(quantity), 0)
         FROM cart_items
         WHERE user_id = ?"
    );

    $stmt->bind_param('i', $userId);
    $stmt->execute();

    $count = $stmt->get_result()->fetch_row()[0];

    $stmt->close();

    return (int) $count;
}

function isFavorite($userId, $productId)
{
    global $conn;

    $stmt = $conn->prepare(
        "SELECT id FROM favorites
         WHERE user_id = ?
         AND product_id = ?"
    );

    $stmt->bind_param(
        'ii', $userId, $productId
    );

    $stmt->execute();

    $exists = $stmt->get_result()->num_rows > 0;

    $stmt->close();

    return $exists;
}

function shopMessage($message, $error = false)
{
    $_SESSION['shop_message'] = [
        'text' => $message,
        'error' => $error
    ];
}

function takeShopMessage()
{
    $message = $_SESSION['shop_message'] ?? null;

    unset($_SESSION['shop_message']);

    return $message;
}

// ========================================
// 6. VOUCHER VA PHI VAN CHUYEN
// ========================================

function shippingFee($subtotal, $method = 'standard')
{
    $options = shippingOptions();

    if (!isset($options[$method])) {
        throw new DomainException('Phương thức vận chuyển không hợp lệ.');
    }

    // Mien phi chi ap dung cho giao tieu chuan
    if ($method === 'standard' &&
        $subtotal >= (int) setting('ship_free_min', '500000')) {
        return 0;
    }

    return $options[$method][1];
}

function calculateVoucher(
    $code,
    $subtotal,
    $lock = false,
    $items = []
) {
    global $conn;

    if ($code === '') {
        return [
            'id' => null,
            'code' => null,
            'discount' => 0
        ];
    }

    $sql = "SELECT * FROM vouchers WHERE code = ?";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);

    $stmt->bind_param('s', $code);
    $stmt->execute();

    $voucher = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$voucher || !$voucher['status']) {
        throw new DomainException(
            'Mã giảm giá không tồn tại hoặc đã bị khóa.'
        );
    }

    // Voucher cua cua hang chi tinh tren hang cua cua hang do
    if ($voucher['seller_id'] !== null) {

        $subtotal = 0;

        foreach ($items as $item) {
            if ((int) $item['seller_id'] === (int) $voucher['seller_id']) {
                $subtotal += $item['line_total'];
            }
        }

        if ($subtotal === 0) {
            throw new DomainException(
                'Mã giảm giá này chỉ dùng cho sản phẩm của cửa hàng phát hành.'
            );
        }
    }

    $today = date('Y-m-d');

    if ($today < $voucher['start_date'] ||
        $today > $voucher['end_date']) {

        throw new DomainException(
            'Mã giảm giá chưa có hiệu lực hoặc đã hết hạn.'
        );
    }

    if ($voucher['used_count'] >=
        $voucher['usage_limit']) {

        throw new DomainException(
            'Mã giảm giá đã hết lượt sử dụng.'
        );
    }

    if ($subtotal < $voucher['min_order']) {
        throw new DomainException(
            'Đơn hàng tối thiểu phải đạt '
            . money($voucher['min_order'])
        );
    }

    if ($voucher['discount_type'] === 'percent') {

        $discount = (int) floor(
            $subtotal * (int) $voucher['discount_value'] / 100
        );

    } else {

        $discount = (int) $voucher['discount_value'];
    }

    if ($voucher['max_discount'] !== null) {

        $discount = min(
            $discount,
            (int) $voucher['max_discount']
        );
    }

    return [
        'id' => (int) $voucher['id'],
        'code' => $voucher['code'],
        'discount' => min(
            $subtotal,
            max(0, $discount)
        )
    ];
}

// ========================================
// 7. DAT HANG VA TINH TONG TIEN
// ========================================

function checkoutQuote(
    $userId,
    $code = '',
    $lock = false,
    $shippingMethod = 'standard'
) {
    global $conn;

    $sql = "SELECT
                p.id AS product_id,
                p.seller_id,
                ci.variant_id,
                IF(v.id IS NULL, p.name,
                    CONCAT(p.name, ' (', v.name, ')')) AS name,
                p.sku,
                COALESCE(v.image, p.image) AS image,
                COALESCE(v.price, p.price) AS price,
                IF(ci.variant_id > 0, COALESCE(v.stock, 0),
                    IF(EXISTS (SELECT 1 FROM product_variants pv
                        WHERE pv.product_id = p.id), 0, p.stock)) AS stock,
                " . visibleSql() . " AS status,
                1 AS category_status,
                ci.quantity
            FROM cart_items ci
            JOIN products p
                ON p.id = ci.product_id
            JOIN categories c
                ON c.id = p.category_id
            LEFT JOIN product_variants v
                ON v.id = ci.variant_id AND v.product_id = p.id
            WHERE ci.user_id = ? AND ci.selected = 1
            ORDER BY p.id ASC, ci.variant_id ASC";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);

    $stmt->bind_param('i', $userId);
    $stmt->execute();

    $items = $stmt->get_result()
                  ->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    if (!$items) {
        throw new DomainException(
            'Bạn chưa chọn sản phẩm nào để mua.'
        );
    }

    $subtotal = 0;

    foreach ($items as &$item) {

        $qty = (int) $item['quantity'];
        $price = (int) $item['price'];

        if (!$item['status'] ||
            !$item['category_status'] ||
            $qty < 1 ||
            $qty > 999 ||
            $qty > $item['stock']) {

            throw new DomainException(
                'Sản phẩm ' . $item['name']
                . ' không còn khả dụng hoặc không đủ tồn kho.'
            );
        }

        if ($price < 0 ||
            $price > intdiv(1000000000, $qty)) {

            throw new DomainException(
                'Giá trị đơn hàng vượt giới hạn.'
            );
        }

        $item['line_total'] = $price * $qty;

        $subtotal += $item['line_total'];

        if ($subtotal > 1000000000) {
            throw new DomainException(
                'Giá trị đơn hàng vượt giới hạn 1 tỷ đồng.'
            );
        }
    }

    unset($item);

    $voucher = calculateVoucher(
        $code, $subtotal, $lock, $items
    );

    $shipping = shippingFee($subtotal, $shippingMethod);

    $total = $subtotal
        + $shipping
        - $voucher['discount'];

    return [
        'items' => $items,
        'subtotal' => $subtotal,
        'shipping' => $shipping,
        'shipping_method' => $shippingMethod,
        'voucher_id' => $voucher['id'],
        'voucher_code' => $voucher['code'],
        'discount' => $voucher['discount'],
        'total' => $total
    ];
}

// Kiem tra so dien thoai Viet Nam va dua ve dang 0912345678.
// Nhan ca +84 912 345 678, 0912.345.678. Sai dinh dang thi tra ve ''.
//   Di dong: 10 so, dau 03, 05, 07, 08, 09
//   Co dinh: 11 so, dau 02
// Dau so doi thi sua ca o frontend/js/main.js va giao_dien_chung/diachi.php
function vnPhone($text)
{
    $phone = preg_replace('/[\s().-]/', '', (string) $text);
    $phone = preg_replace('/^(\+84|84)0?/', '0', $phone);

    return preg_match(
        '/^(0(3[2-9]|5[25689]|7[06-9]|8[1-9]|9[0-9])[0-9]{7}|02[0-9]{9})$/D',
        $phone
    ) ? $phone : '';
}

const PHONE_ERROR = 'Số điện thoại không đúng định dạng Việt Nam. Ví dụ: 0912345678.';

// 34 tinh, thanh pho. Dung cho noi ban va bo loc.
function provinces()
{
    return [
        'Hà Nội', 'TP. Hồ Chí Minh', 'Hải Phòng', 'Đà Nẵng', 'Cần Thơ', 'Huế',
        'An Giang', 'Bắc Ninh', 'Cà Mau', 'Cao Bằng', 'Đắk Lắk', 'Điện Biên',
        'Đồng Nai', 'Đồng Tháp', 'Gia Lai', 'Hà Tĩnh', 'Hưng Yên', 'Khánh Hòa',
        'Lai Châu', 'Lạng Sơn', 'Lào Cai', 'Lâm Đồng', 'Nghệ An', 'Ninh Bình',
        'Phú Thọ', 'Quảng Ngãi', 'Quảng Ninh', 'Quảng Trị', 'Sơn La',
        'Tây Ninh', 'Thái Nguyên', 'Thanh Hóa', 'Tuyên Quang', 'Vĩnh Long'
    ];
}

// O chon tinh, thanh pho trong cac form
function provinceSelect($name, $value)
{
    $html = '<select name="' . e($name) . '" id="' . e($name) . '">'
        . '<option value="">Chưa chọn</option>';

    foreach (provinces() as $province) {
        $html .= '<option' . ($province === $value ? ' selected' : '') . '>'
            . e($province) . '</option>';
    }

    return $html . '</select>';
}

// Tim ten tinh, thanh pho trong mot dia chi da nhap san
function provinceIn($address)
{
    foreach (provinces() as $province) {
        if (mb_stripos((string) $address, str_replace('TP. ', '', $province)) !== false) {
            return $province;
        }
    }

    return '';
}

function conditionText($condition)
{
    return $condition === 'used' ? 'Đã sử dụng' : 'Mới';
}

// Moi voucher dang phat hanh, kem so tien giam hoac ly do chua dung duoc.
// $items: san pham sap mua; moi dong can seller_id va line_total.
function voucherChoices($userId, array $items)
{
    $subtotal = array_sum(array_column($items, 'line_total'));
    $sellers = array_map('intval', array_column($items, 'seller_id'));
    $list = [];

    foreach (dbAll(
        "SELECT v.*, s.name AS shop_name,
                EXISTS (SELECT 1 FROM voucher_saves vs
                    WHERE vs.voucher_id = v.id AND vs.user_id = ?) AS saved
         FROM vouchers v LEFT JOIN shops s ON s.seller_id = v.seller_id
         WHERE v.status = 1 AND v.used_count < v.usage_limit
         AND CURDATE() BETWEEN v.start_date AND v.end_date
         ORDER BY v.id DESC LIMIT 100",
        [(int) $userId]
    ) as $v) {

        // Voucher cua cua hang khong co trong don thi khong can hien
        if ($v['seller_id'] !== null &&
            !in_array((int) $v['seller_id'], $sellers, true)) {
            continue;
        }

        $v['discount'] = 0;
        $v['reason'] = '';

        try {
            $v['discount'] = calculateVoucher(
                $v['code'], $subtotal, false, $items
            )['discount'];
        } catch (DomainException $ex) {
            $v['reason'] = $ex->getMessage();
        }

        $list[] = $v;
    }

    // Ma dung duoc va giam nhieu nhat len dau
    usort($list, function ($a, $b) {
        return $b['discount'] - $a['discount'];
    });

    return $list;
}

// Cau mo ta ngan cua voucher
function voucherText($v)
{
    return 'Giảm ' . ($v['discount_type'] === 'percent'
        ? (int) $v['discount_value'] . '%'
        : money($v['discount_value']));
}

function voucherRule($v)
{
    return ($v['min_order'] > 0
            ? 'Đơn từ ' . money($v['min_order']) : 'Mọi đơn hàng')
        . ($v['max_discount'] !== null
            ? ', tối đa ' . money($v['max_discount']) : '') . '.';
}

// Tat ca anh cua san pham: dai dien, anh phu, anh phan loai
function productGallery($product, array $variants = [])
{
    $files = array_merge(
        [$product['image']],
        array_column(dbAll(
            "SELECT image FROM product_images WHERE product_id = ? ORDER BY id",
            [(int) $product['id']]
        ), 'image'),
        array_column($variants, 'image')
    );

    $gallery = [];

    foreach ($files as $file) {
        if ($path = productImage($file)) {
            $gallery[$file] = $path;
        }
    }

    return $gallery;
}

function checkoutSignature($quote)
{
    $data = [

        'items' => array_map(function ($item) {

            return [
                (int) $item['product_id'],
                (int) $item['variant_id'],
                (int) $item['quantity'],
                (int) $item['price']
            ];

        }, $quote['items']),

        'voucher_id' => $quote['voucher_id'],
        'shipping_method' => $quote['shipping_method'],
        'subtotal' => $quote['subtotal'],
        'shipping' => $quote['shipping'],
        'discount' => $quote['discount'],
        'total' => $quote['total']
    ];

    return hash(
        'sha256',
        json_encode($data)
    );
}

// ========================================
// 8. TRANG THAI DON HANG
// ========================================

function orderStatusText($status)
{
    $labels = [
        'pending' => 'Chờ xác nhận',
        'confirmed' => 'Đã xác nhận',
        'shipping' => 'Đang giao hàng',
        'completed' => 'Hoàn thành',
        'cancelled' => 'Đã hủy'
    ];

    return $labels[$status] ?? $status;
}

function paymentStatusText($status)
{
    $labels = [
        'unpaid' => 'Chưa thanh toán',
        'paid' => 'Đã thanh toán',
        'failed' => 'Thanh toán thất bại'
    ];

    return $labels[$status] ?? $status;
}

// ========================================
// 9. KHOA BI MAT VA CHU KY THANH TOAN
// ========================================

function demoChecksumKey()
{
    $path = dirname(ROOT, 2)
        . '/qlbanhang-demo.key';

    if (!is_readable($path)) {

        throw new RuntimeException(
            'Chưa cấu hình khóa thanh toán Demo.'
        );
    }

    $key = trim(file_get_contents($path));

    if (!preg_match('/^[a-f0-9]{64}$/', $key)) {

        throw new RuntimeException(
            'Khóa thanh toán Demo không hợp lệ.'
        );
    }

    return $key;
}

// Tao chu ky HMAC-SHA256
function demoSign(array $data)
{
    ksort($data, SORT_STRING);

    $parts = [];

    foreach ($data as $key => $value) {

        if (!is_string($value) && !is_int($value)) {

            throw new InvalidArgumentException(
                'Dữ liệu chữ ký không hợp lệ.'
            );
        }

        $parts[] = $key . '=' . $value;
    }

    return hash_hmac(
        'sha256',
        implode('&', $parts),
        demoChecksumKey()
    );
}

// ========================================
// 10. KHOI TAO GIAO DICH THANH TOAN
// ========================================

function createDemoPayment($orderId, $amount)
{
    global $conn;

    if ($amount <= 0 || $amount > 1000000000) {

        throw new DomainException(
            'Số tiền thanh toán trực tuyến không hợp lệ.'
        );
    }

    $gatewayCode = (int) $orderId;

    $linkId = bin2hex(random_bytes(16));

    // Thoi han thanh toan 15 phut
    $expiresAt = time() + 15 * 60;

    $stmt = $conn->prepare(
        "INSERT INTO payments (
            order_id,
            provider,
            gateway_order_code,
            payment_link_id,
            amount,
            currency,
            status,
            expires_at
        )
        VALUES (
            ?, 'demo', ?, ?, ?,
            'VND', 'pending', ?
        )"
    );

    $stmt->bind_param(
        'iisii',
        $orderId,
        $gatewayCode,
        $linkId,
        $amount,
        $expiresAt
    );

    $stmt->execute();
    $stmt->close();
}

function getDemoPayment(
    $orderId,
    $lock = false
) {
    global $conn;

    $sql = "SELECT * FROM payments
            WHERE order_id = ?
            AND provider = 'demo'";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);

    $stmt->bind_param('i', $orderId);
    $stmt->execute();

    $payment = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $payment;
}

// ========================================
// 11. XU LY GIAO DICH THAT BAI
// ========================================

function closeDemoPayment(
    $order,
    $payment,
    $state
) {
    global $conn;

    if (!in_array(
        $state,
        ['failed', 'cancelled', 'expired'],
        true
    )) {
        throw new DomainException(
            'Trạng thái giao dịch không hợp lệ.'
        );
    }

    if ($payment['status'] !== 'pending' ||
        $order['status'] !== 'pending' ||
        $order['payment_status'] !== 'unpaid' ||
        $order['payment_method'] !== 'online') {

        throw new DomainException(
            'Giao dịch không còn đủ điều kiện kết thúc.'
        );
    }

    $orderId = (int) $order['id'];
    $paymentId = (int) $payment['id'];

    // Hoan ton kho, luot voucher va dong phan don cua cac cua hang
    restoreOrder($order, 'Hoàn kho đơn');

    // Cap nhat giao dich
    $stmt = $conn->prepare(
        "UPDATE payments
         SET status = ?
         WHERE id = ?
         AND status = 'pending'"
    );

    $stmt->bind_param(
        'si', $state, $paymentId
    );

    $stmt->execute();

    if ($stmt->affected_rows !== 1) {

        throw new DomainException(
            'Trạng thái thanh toán đã thay đổi.'
        );
    }

    $stmt->close();

    // Huy don hang
    $stmt = $conn->prepare(
        "UPDATE orders
         SET status = 'cancelled',
             payment_status = 'failed'
         WHERE id = ?"
    );

    $stmt->bind_param('i', $orderId);

    $stmt->execute();
    $stmt->close();
}

// ========================================
// 12. HUY VA KIEM TRA HET HAN
// ========================================

function finishDemoOrder(
    $orderId,
    $cancel = false
) {
    global $conn;

    $conn->begin_transaction();

    try {

        $stmt = $conn->prepare(
            "SELECT * FROM orders
             WHERE id = ?
             FOR UPDATE"
        );

        $stmt->bind_param('i', $orderId);
        $stmt->execute();

        $order = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        $payment = getDemoPayment($orderId, true);

        if (!$order ||
            !$payment ||
            $payment['status'] !== 'pending') {

            $conn->commit();

            return false;
        }

        $expired =
            (int) $payment['expires_at'] <= time();

        if (!$cancel && !$expired) {

            $conn->commit();

            return false;
        }

        $state = $expired
            ? 'expired'
            : 'cancelled';

        closeDemoPayment(
            $order, $payment, $state
        );

        $conn->commit();

        return true;

    } catch (Throwable $ex) {

        $conn->rollback();

        throw $ex;
    }
}

function expireDemoPayments()
{
    global $conn;

    $now = time();

    $stmt = $conn->prepare(
        "SELECT order_id
         FROM payments
         WHERE provider = 'demo'
         AND status = 'pending'
         AND expires_at <= ?
         ORDER BY id
         LIMIT 100"
    );

    $stmt->bind_param('i', $now);

    $stmt->execute();

    $rows = $stmt->get_result()
                 ->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    $count = 0;

    foreach ($rows as $row) {

        if (finishDemoOrder(
            (int) $row['order_id']
        )) {
            $count++;
        }
    }

    return $count;
}

function demoPaymentStatus($status)
{
    $labels = [
        'pending' => 'Chờ thanh toán',
        'paid' => 'Đã thanh toán',
        'failed' => 'Giao dịch thất bại',
        'cancelled' => 'Đã hủy thanh toán',
        'expired' => 'Đã hết hạn'
    ];

    return $labels[$status] ?? $status;
}

// ========================================
// 13. LUU NHAT KY WEBHOOK
// ========================================

function recordDemoEvent(
    $paymentId,
    $data,
    $result
) {
    global $conn;

    $eventKey = $data['reference'];

    $type = $data['code'] === '00'
        ? 'payment_success'
        : 'payment_failed';

    $amount = (int) $data['amount'];

    $payload = json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );

    $stmt = $conn->prepare(
        "INSERT INTO payment_events (
            payment_id,
            event_key,
            event_type,
            amount,
            signature_valid,
            result,
            payload
        )
        VALUES (?, ?, ?, ?, 1, ?, ?)"
    );

    $stmt->bind_param(
        'ississ',
        $paymentId,
        $eventKey,
        $type,
        $amount,
        $result,
        $payload
    );

    $stmt->execute();
    $stmt->close();
}

// ========================================
// 14. GUI WEBHOOK THANH TOAN DEMO
// ========================================

function sendDemoWebhook(
    array $payment,
    $success = true
) {

    $data = [

        'orderCode' =>
            (int) $payment['gateway_order_code'],

        'amount' =>
            (int) $payment['amount'],

        'currency' =>
            $payment['currency'],

        'paymentLinkId' =>
            $payment['payment_link_id'],

        'reference' =>
            ($success ? 'DEMO-OK-' : 'DEMO-FAIL-')
            . $payment['payment_link_id'],

        'code' => $success ? '00' : '99'
    ];

    return postDemoWebhook($data);
}

// Ky du lieu va gui toi webhook cuc bo
function postDemoWebhook(array $data)
{
    $payload = json_encode([
        'data' => $data,
        'signature' => demoSign($data)
    ], JSON_THROW_ON_ERROR);

    // Dia chi webhook cuc bo
    $endpoint =
        'http://127.0.0.1:' . (int) ($_SERVER['SERVER_PORT'] ?? 80)
        . url('backend/xac_nhan_thanh_toan/webhook.php');

    $ch = curl_init($endpoint);

    curl_setopt_array($ch, [

        CURLOPT_POST => true,

        CURLOPT_POSTFIELDS => $payload,

        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json'
        ],

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_CONNECTTIMEOUT => 3,

        CURLOPT_TIMEOUT => 10,

        CURLOPT_PROXY => '',

        CURLOPT_FOLLOWLOCATION => false
    ]);

    $response = curl_exec($ch);

    $status = curl_getinfo(
        $ch, CURLINFO_HTTP_CODE
    );

    $error = curl_error($ch);

    curl_close($ch);

    if ($response === false) {

        error_log($error);

        throw new RuntimeException(
            'Không thể kết nối webhook.'
        );
    }

    $result = json_decode($response, true);

    if ($status < 200 ||
        $status >= 300 ||
        !is_array($result)) {

        throw new RuntimeException(
            'Webhook từ chối giao dịch. HTTP '
            . $status
        );
    }

    return $result;
}

// ========================================
// 15. DAT LAI DON HANG THAT BAI
// ========================================

function retryDemoOrder($orderId, $userId)
{
    global $conn;

    $conn->begin_transaction();

    try {

        $stmt = $conn->prepare(
            "SELECT id
             FROM users
             WHERE id = ?
             AND status = 1
             AND role IN ('customer', 'seller')
             FOR UPDATE"
        );

        $stmt->bind_param('i', $userId);
        $stmt->execute();

        $active = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$active) {

            throw new DomainException(
                'Tài khoản không hợp lệ.'
            );
        }

        // Kiem tra quyen so huu don hang
        $stmt = $conn->prepare(
            "SELECT id
             FROM orders
             WHERE id = ?
             AND user_id = ?
             AND payment_method = 'online'
             AND status = 'cancelled'
             AND payment_status = 'failed'
             FOR UPDATE"
        );

        $stmt->bind_param(
            'ii', $orderId, $userId
        );

        $stmt->execute();

        $order = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$order) {

            throw new DomainException(
                'Đơn hàng không đủ điều kiện đặt lại.'
            );
        }

        // Lay san pham cua don hang cu
        $stmt = $conn->prepare(
            "SELECT
                oi.product_id,
                oi.variant_id,
                oi.quantity,
                p.name,
                IF(oi.variant_id > 0, COALESCE(v.stock, 0),
                    p.stock) AS stock,
                " . visibleSql() . " AS status,
                1 AS category_status,
                COALESCE(ci.quantity, 0) AS cart_qty

             FROM order_items oi

             JOIN products p
                ON p.id = oi.product_id

             JOIN categories c
                ON c.id = p.category_id

             LEFT JOIN product_variants v
                ON v.id = oi.variant_id

             LEFT JOIN cart_items ci
                ON ci.product_id = p.id
                AND ci.variant_id = oi.variant_id
                AND ci.user_id = ?

             WHERE oi.order_id = ?

             ORDER BY p.id

             FOR UPDATE"
        );

        $stmt->bind_param(
            'ii', $userId, $orderId
        );

        $stmt->execute();

        $items = $stmt->get_result()
                      ->fetch_all(MYSQLI_ASSOC);

        $stmt->close();

        if (!$items) {

            throw new DomainException(
                'Không có sản phẩm để đặt lại.'
            );
        }

        // Dua san pham tro lai gio hang
        $stmt = $conn->prepare(
            "INSERT INTO cart_items (
                user_id,
                product_id,
                variant_id,
                quantity
            )
            VALUES (?, ?, ?, ?)

            ON DUPLICATE KEY UPDATE
            quantity = VALUES(quantity), selected = 1"
        );

        foreach ($items as $item) {

            $qty = max(
                (int) $item['quantity'],
                (int) $item['cart_qty']
            );

            if (!$item['status'] ||
                !$item['category_status'] ||
                $qty > $item['stock'] ||
                $qty > 999 ||
                $qty < 1) {

                throw new DomainException(
                    'Không đủ hàng để đặt lại: '
                    . $item['name']
                );
            }

            $productId = (int) $item['product_id'];

            $variantId = (int) $item['variant_id'];

            $stmt->bind_param(
                'iiii',
                $userId,
                $productId,
                $variantId,
                $qty
            );

            $stmt->execute();
        }

        $stmt->close();

        $conn->commit();

    } catch (Throwable $ex) {

        $conn->rollback();

        throw $ex;
    }
}

// ========================================
// LOI PHAN QUYEN: ADMIN - SELLER - CUSTOMER
// Moi kiem tra quyen deu thuc hien o may chu.
// ========================================

// ========================================
// 16. TRUY VAN CSDL NGAN GON (LUON DUNG PREPARED STATEMENT)
// ========================================

function dbQuery($sql, array $params = [])
{
    global $conn;

    $stmt = $conn->prepare($sql);

    if ($params) {

        $types = '';

        foreach ($params as $value) {
            $types .= is_int($value) ? 'i' : 's';
        }

        $params = array_values($params);

        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();

    return $stmt;
}

function dbAll($sql, array $params = [])
{
    return dbQuery($sql, $params)
        ->get_result()->fetch_all(MYSQLI_ASSOC);
}

function dbRow($sql, array $params = [])
{
    return dbQuery($sql, $params)->get_result()->fetch_assoc();
}

function dbVal($sql, array $params = [])
{
    $row = dbQuery($sql, $params)->get_result()->fetch_row();

    return $row ? $row[0] : null;
}

function dbRun($sql, array $params = [])
{
    return dbQuery($sql, $params)->affected_rows;
}

// ========================================
// 17. TRANG LOI 401, 403, 404
// ========================================

function abortPage($code, $message)
{
    global $conn;

    http_response_code($code);

    $wantsJson = strpos(
        $_SERVER['HTTP_ACCEPT'] ?? '',
        'application/json'
    ) === 0 || ($_GET['status'] ?? '') === '1';

    if ($wantsJson) {

        header('Content-Type: application/json; charset=utf-8');

        echo json_encode(
            ['error' => $code, 'message' => $message],
            JSON_UNESCAPED_UNICODE
        );

        exit;
    }

    $titles = [
        400 => 'Yêu cầu không hợp lệ',
        401 => 'Bạn cần đăng nhập',
        403 => 'Không có quyền truy cập',
        404 => 'Không tìm thấy trang'
    ];

    $pageTitle = $titles[$code] ?? 'Có lỗi xảy ra';

    require_once __DIR__ . '/../../frontend/giao_dien_chung/header.php';

    echo '<main class="container shopping-page"><div class="shopping-empty error-page">'
        . '<div class="error-code">' . (int) $code . '</div>'
        . '<h2>' . e($pageTitle) . '</h2><p>' . e($message) . '</p>'
        . '<a class="btn btn-primary" href="'
        . e(url($code === 401 ? 'frontend/dang_nhap/login.php' : homeOf(currentUser()))) . '">'
        . ($code === 401 ? 'Đăng nhập' : 'Về trang chính')
        . '</a></div></main>';

    require __DIR__ . '/../../frontend/giao_dien_chung/footer.php';

    exit;
}

function homeOf($user)
{
    $homes = [
        'admin' => 'frontend/admin/index.php',
        'seller' => 'frontend/seller/index.php'
    ];

    return $homes[$user['role'] ?? ''] ?? 'index.php';
}

// ========================================
// 18. NHAT KY HOAT DONG
// ========================================

function audit($action, $target, $detail = '')
{
    $user = currentUser();

    dbRun(
        "INSERT INTO audit_logs
            (actor_id, actor_name, actor_role, action, target, detail, ip)
         VALUES (?, ?, ?, ?, ?, ?, ?)",
        [
            $user ? (int) $user['id'] : null,
            $user['fullname'] ?? 'Hệ thống',
            $user['role'] ?? 'system',
            $action,
            $target,
            mb_substr($detail, 0, 1000),
            $_SERVER['REMOTE_ADDR'] ?? ''
        ]
    );
}

// ========================================
// 19. CAU HINH HE THONG
// ========================================

function setting($name, $default = '')
{
    static $settings = null;

    if ($settings === null) {

        try {
            $settings = array_column(
                dbAll("SELECT name, value FROM settings"),
                'value',
                'name'
            );
        } catch (mysqli_sql_exception $ex) {
            $settings = [];
        }
    }

    return $settings[$name] ?? $default;
}

function shippingOptions()
{
    return [
        'standard' => [
            'Giao tiêu chuẩn', (int) setting('ship_fee', '30000')
        ],
        'express' => [
            'Giao nhanh', (int) setting('ship_express', '50000')
        ]
    ];
}

// ========================================
// 20. CUA HANG VA SAN PHAM DUOC PHEP HIEN THI
// ========================================

// Dieu kien SQL: p = products, c = categories
function visibleSql()
{
    return "(p.status = 1 AND p.approval = 'approved' AND c.status = 1
        AND NOT EXISTS (SELECT 1 FROM categories pc
            WHERE pc.id = c.parent_id AND pc.status = 0)
        AND (p.seller_id IS NULL OR EXISTS (
            SELECT 1 FROM users su
            LEFT JOIN shops sh ON sh.seller_id = su.id
            WHERE su.id = p.seller_id AND su.status = 1
            AND su.role = 'seller'
            AND COALESCE(sh.status, 'active') = 'active')))";
}

function shopOf($sellerId)
{
    $sql = "SELECT * FROM shops WHERE seller_id = ?";
    $shop = dbRow($sql, [(int) $sellerId]);

    if (!$shop) {

        dbRun(
            "INSERT IGNORE INTO shops (seller_id, name, phone, email, address)
             SELECT id, fullname, phone, email, address FROM users
             WHERE id = ? AND role = 'seller'",
            [(int) $sellerId]
        );

        $shop = dbRow($sql, [(int) $sellerId]);
    }

    return $shop;
}

// Seller bi dinh chi chi duoc xem, khong duoc dang ban them
function requireActiveShop($user)
{
    if ($user['role'] !== 'seller') {
        return;
    }

    $shop = shopOf((int) $user['id']);

    if (!$shop || $shop['status'] !== 'active') {

        throw new DomainException(
            'Cửa hàng đang bị tạm đình chỉ: '
            . ($shop['violation_note'] ?? 'vui lòng liên hệ quản trị viên.')
        );
    }
}

// ========================================
// 21. TON KHO VA PHAN LOAI SAN PHAM
// ========================================

function variantsOf($productId)
{
    return dbAll(
        "SELECT * FROM product_variants WHERE product_id = ? ORDER BY id",
        [(int) $productId]
    );
}

function logStock($productId, $variantId, $change, $reason)
{
    $user = currentUser();

    dbRun(
        "INSERT INTO stock_logs
            (product_id, variant_id, user_id, change_qty, stock_after, reason)
         SELECT id, ?, ?, ?, stock, ? FROM products WHERE id = ?",
        [
            (int) $variantId,
            $user ? (int) $user['id'] : null,
            (int) $change,
            $reason,
            (int) $productId
        ]
    );
}

// Tang (+) hoac giam (-) ton kho, khong bao gio am
function changeStock($productId, $variantId, $change, $reason)
{
    $productId = (int) $productId;
    $variantId = (int) $variantId;
    $change = (int) $change;

    if ($change === 0) {
        return;
    }

    $ok = dbRun(
        "UPDATE products SET stock = stock + ?
         WHERE id = ? AND CAST(stock AS SIGNED) + ? >= 0",
        [$change, $productId, $change]
    ) === 1;

    if ($ok && $variantId > 0) {

        $exists = dbVal(
            "SELECT id FROM product_variants WHERE id = ? FOR UPDATE",
            [$variantId]
        );

        // Phan loai da bi xoa: chi cong lai vao tong ton kho
        if ($exists) {

            $ok = dbRun(
                "UPDATE product_variants SET stock = stock + ?
                 WHERE id = ? AND product_id = ?
                 AND CAST(stock AS SIGNED) + ? >= 0",
                [$change, $variantId, $productId, $change]
            ) === 1;

        } elseif ($change < 0) {

            $ok = false;
        }
    }

    if (!$ok) {
        throw new DomainException('Sản phẩm không đủ tồn kho.');
    }

    logStock($productId, $variantId, $change, $reason);
}

// Hoan ton kho va luot voucher khi don bi huy
function restoreOrder($order, $reason)
{
    $items = dbAll(
        "SELECT product_id, variant_id, quantity FROM order_items
         WHERE order_id = ? ORDER BY product_id, variant_id",
        [(int) $order['id']]
    );

    if (!$items) {
        throw new DomainException('Đơn hàng không có chi tiết sản phẩm.');
    }

    foreach ($items as $item) {

        changeStock(
            $item['product_id'],
            $item['variant_id'],
            (int) $item['quantity'],
            $reason . ' ' . $order['order_code']
        );
    }

    if ($order['voucher_id'] !== null) {

        dbRun(
            "UPDATE vouchers SET used_count = used_count - 1
             WHERE id = ? AND used_count > 0",
            [(int) $order['voucher_id']]
        );
    }

    dbRun(
        "UPDATE order_fulfilments SET status = 'cancelled' WHERE order_id = ?",
        [(int) $order['id']]
    );
}

// ========================================
// 22. TRANG THAI DON THEO TUNG CUA HANG
// ========================================

// Admin chuyen ca don: keo cac cua hang theo kip
function pushFulfilments($orderId, $status)
{
    dbRun(
        "UPDATE order_fulfilments SET status = ?
         WHERE order_id = ? AND status <> 'cancelled'
         AND FIELD(status, 'pending', 'confirmed', 'shipping', 'completed')
           < FIELD(?, 'pending', 'confirmed', 'shipping', 'completed')",
        [$status, (int) $orderId, $status]
    );

    // Admin hoan thanh don: coi nhu khach da nhan du hang
    if ($status === 'completed') {
        markReceived($orderId);
    }
}

// Ghi nhan khach da nhan hang ($sellerId = null: moi cua hang trong don)
function markReceived($orderId, $sellerId = null)
{
    return dbRun(
        // Giu nguyen updated_at (ngay giao den noi): han doi tra tinh tu ngay do,
        // bam da nhan hang khong lam han bi tinh lai tu dau
        "UPDATE order_fulfilments
         SET received_at = NOW(), updated_at = updated_at
         WHERE order_id = ? AND (? = -1 OR seller_id = ?)
         AND status = 'completed' AND received_at IS NULL",
        [
            (int) $orderId,
            $sellerId === null ? -1 : (int) $sellerId,
            (int) $sellerId
        ]
    );
}

// Khach quen bam xac nhan: tu dong nhan sau so ngay duoc doi tra
function autoReceive()
{
    global $conn;

    $late = dbAll(
        "SELECT f.order_id, f.seller_id FROM order_fulfilments f
         WHERE f.status = 'completed' AND f.received_at IS NULL
         AND f.updated_at < NOW() - INTERVAL ? DAY
         AND NOT EXISTS (SELECT 1 FROM support_requests r
            WHERE r.order_id = f.order_id AND r.type = 'return'
            AND r.status = 'pending')
         LIMIT 50",
        [max(1, (int) setting('return_days', '15'))]
    );

    foreach ($late as $part) {

        $conn->begin_transaction();

        try {
            // Khoa don truoc, cung thu tu voi cac trang khac
            dbVal(
                "SELECT id FROM orders WHERE id = ? FOR UPDATE",
                [(int) $part['order_id']]
            );
            markReceived($part['order_id'], $part['seller_id']);
            syncOrderStatus($part['order_id']);
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log($ex->getMessage());
        }
    }
}

// Ten trang thai phan don cua mot cua hang
function fulfilmentText($part)
{
    if ($part['status'] !== 'completed') {
        return orderStatusText($part['status']);
    }

    return $part['received_at'] ? 'Đã nhận hàng' : 'Đã giao, chờ xác nhận';
}

// Ten trang thai ca don, co tinh buoc cho khach nhan hang
function orderStageText($order)
{
    if ($order['status'] === 'shipping') {

        $left = dbRow(
            "SELECT SUM(status <> 'completed') AS moving,
                    SUM(received_at IS NULL) AS waiting
             FROM order_fulfilments
             WHERE order_id = ? AND status <> 'cancelled'",
            [(int) $order['id']]
        );

        if ($left && $left['moving'] !== null && (int) $left['moving'] === 0) {
            return (int) $left['waiting'] === 0
                ? 'Đã nhận hàng'
                : 'Đã giao, chờ xác nhận';
        }
    }

    return orderStatusText($order['status']);
}

// Bieu thuc SQL: khach da nhan san pham oi trong don o
function receivedSql()
{
    return "(o.status = 'completed' OR EXISTS (
        SELECT 1 FROM order_fulfilments rf
        WHERE rf.order_id = oi.order_id
        AND rf.seller_id = COALESCE(oi.seller_id, 0)
        AND rf.received_at IS NOT NULL AND rf.status = 'completed'))";
}

// Seller cap nhat phan cua minh: don chung theo cua hang cham nhat
function syncOrderStatus($orderId)
{
    $rank = ['pending' => 0, 'confirmed' => 1, 'shipping' => 2, 'completed' => 3];

    $order = dbRow(
        "SELECT status, payment_status FROM orders WHERE id = ? FOR UPDATE",
        [(int) $orderId]
    );

    if (!$order || !isset($rank[$order['status']])) {
        return;
    }

    $lowest = 3;

    foreach (dbAll(
        "SELECT status, received_at FROM order_fulfilments
         WHERE order_id = ? AND status <> 'cancelled'",
        [(int) $orderId]
    ) as $part) {

        $level = $rank[$part['status']] ?? 0;

        // Cua hang bao da giao nhung khach chua xac nhan thi chua hoan thanh
        if ($level === 3 && !$part['received_at']) {
            $level = 2;
        }

        $lowest = min($lowest, $level);
    }

    // Seller khong duoc tu xac nhan da thu tien COD
    if ($lowest === 3 && $order['payment_status'] !== 'paid') {
        $lowest = 2;
    }

    if ($lowest > $rank[$order['status']]) {

        dbRun(
            "UPDATE orders SET status = ? WHERE id = ?",
            [array_search($lowest, $rank, true), (int) $orderId]
        );
    }
}

// ========================================
// 23. YEU CAU HUY, DOI TRA, HOAN TIEN
// ========================================

function requestTypeText($type)
{
    $labels = [
        'cancel' => 'Hủy đơn',
        'return' => 'Đổi trả / hoàn tiền',
        'payment' => 'Hỗ trợ thanh toán'
    ];

    return $labels[$type] ?? $type;
}

// Don dang o buoc nay thi khach gui duoc loai yeu cau nao:
//   chua giao -> huy, da giao va con han -> doi tra,
//   dang giao -> chua gui duoc, don tra truc tuyen -> ho tro thanh toan
function requestTypes($order)
{
    $orderId = (int) $order['id'];
    $types = [];

    $parts = dbRow(
        "SELECT SUM(status IN ('shipping', 'completed')) AS sent,
                SUM(status = 'completed'
                    AND updated_at >= NOW() - INTERVAL ? DAY) AS arrived
         FROM order_fulfilments WHERE order_id = ?",
        [(int) setting('return_days', '15'), $orderId]
    );

    if (in_array($order['status'], ['pending', 'confirmed'], true) &&
        (int) $parts['sent'] === 0 &&
        ($order['payment_method'] === 'cod' ||
            $order['payment_status'] === 'paid')) {
        $types[] = 'cancel';
    }

    if ($order['status'] !== 'cancelled' && (int) $parts['arrived'] > 0) {
        $types[] = 'return';
    }

    if ($order['payment_method'] === 'online') {
        $types[] = 'payment';
    }

    // Bo loai da co yeu cau dang hoac da xu ly cho ca don
    $used = array_column(dbAll(
        "SELECT DISTINCT type FROM support_requests
         WHERE order_id = ? AND seller_id = 0 AND (status = 'pending'
            OR (type <> 'payment' AND status IN ('approved', 'refunded')))",
        [$orderId]
    ), 'type');

    return array_values(array_diff($types, $used));
}

function requestStatusText($status)
{
    $labels = [
        'pending' => 'Chờ xử lý',
        'approved' => 'Đã duyệt, chờ hoàn tiền',
        'refunded' => 'Đã hoàn tiền',
        'resolved' => 'Đã giải quyết',
        'rejected' => 'Từ chối'
    ];

    return $labels[$status] ?? $status;
}

// So tien hoan do may chu tinh, khong nhan tu trinh duyet
function refundAmount($order, $sellerId)
{
    if ((int) $sellerId === 0) {
        return (int) $order['total'];
    }

    $part = (int) dbVal(
        "SELECT COALESCE(SUM(line_total), 0) FROM order_items
         WHERE order_id = ? AND seller_id = ?",
        [(int) $order['id'], (int) $sellerId]
    );

    $goods = (int) $order['subtotal'];

    return $goods > 0
        ? (int) floor(
            $part * ($goods - (int) $order['discount_amount']) / $goods
        )
        : 0;
}

// ----- VI DIEN TU (tuong trung, khong phai tien that) -----

function walletName()
{
    return 'Ví ' . setting('site_name', 'qlbanhang');
}

function walletBalance($userId)
{
    return (int) dbVal(
        "SELECT balance FROM wallets WHERE user_id = ?", [(int) $userId]
    );
}

// Cong ($amount > 0) hoac tru ($amount < 0) tien trong vi.
// Goi ben trong giao dich. $ref la duy nhat nen moi viec chi tinh tien mot lan.
function walletChange($userId, $amount, $ref, $note, $orderId = null)
{
    $userId = (int) $userId;
    $amount = (int) $amount;

    if ($amount === 0) {
        throw new DomainException('Số tiền không hợp lệ.');
    }

    dbRun("INSERT IGNORE INTO wallets (user_id) VALUES (?)", [$userId]);

    // Khoa vi de hai giao dich cung luc khong tinh sai so du
    $after = $amount + (int) dbVal(
        "SELECT balance FROM wallets WHERE user_id = ? FOR UPDATE", [$userId]
    );

    if ($after < 0) {
        throw new DomainException('Số dư ví không đủ.');
    }

    if (dbVal("SELECT 1 FROM wallet_logs WHERE ref = ?", [$ref])) {
        throw new DomainException('Giao dịch ví này đã được thực hiện.');
    }

    dbRun("UPDATE wallets SET balance = ? WHERE user_id = ?", [$after, $userId]);

    dbRun(
        "INSERT INTO wallet_logs (user_id, amount, balance_after, order_id, ref, note)
         VALUES (?, ?, ?, ?, ?, ?)",
        [$userId, $amount, $after, $orderId, $ref, $note]
    );

    return $after;
}

// Tra ca don bang vi: tru tien, ghi giao dich va danh dau da thanh toan.
// Goi trong giao dich tao don.
function payOrderByWallet($userId, $orderId, $orderCode, $total)
{
    walletChange($userId, -(int) $total, 'PAY-' . (int) $orderId,
        'Thanh toán đơn ' . $orderCode, (int) $orderId);

    dbRun(
        "INSERT INTO payments (order_id, provider, gateway_order_code,
            payment_link_id, amount, currency, status, expires_at,
            transaction_ref, paid_at)
         VALUES (?, 'demo', ?, ?, ?, 'VND', 'paid', ?, ?, NOW())",
        [
            (int) $orderId, (int) $orderId, bin2hex(random_bytes(16)),
            (int) $total, time(), 'PAY-' . (int) $orderId
        ]
    );

    dbRun("UPDATE orders SET payment_status = 'paid' WHERE id = ?", [(int) $orderId]);
}

// Don nay da tra bang vi hay khong (xem trong so giao dich cua vi)
function paidByWallet($orderId)
{
    return (bool) dbVal(
        "SELECT 1 FROM wallet_logs WHERE ref = ?", ['PAY-' . (int) $orderId]
    );
}

// Hoan tien mot yeu cau da duyet vao vi cua khach. Goi trong giao dich.
function refundToWallet(array $request, array $order, $adminId)
{
    $amount = (int) $request['refund_amount'];

    $refunded = (int) dbVal(
        "SELECT COALESCE(SUM(refund_amount), 0) FROM support_requests
         WHERE order_id = ? AND status = 'refunded'",
        [(int) $order['id']]
    );

    // Khong bao gio hoan qua so tien khach da tra
    if ($order['payment_status'] !== 'paid' ||
        $refunded + $amount > (int) $order['total']) {
        throw new DomainException('Số tiền hoàn vượt quá số tiền khách đã trả.');
    }

    $ref = 'REFUND-' . (int) $request['id'];

    walletChange($order['user_id'], $amount, $ref,
        'Hoàn tiền đơn ' . $order['order_code'], (int) $order['id']);

    dbRun(
        "UPDATE support_requests SET status = 'refunded', refund_ref = ?,
            refunded_at = NOW(), handled_by = ? WHERE id = ?",
        [$ref, (int) $adminId, (int) $request['id']]
    );

    audit('refund_wallet', 'request#' . $request['id'],
        $order['order_code'] . ' ' . money($amount));
}

// Webhook goi ham nay SAU KHI da xac minh chu ky
function applyRefundWebhook(array $data)
{
    global $conn;

    if (!preg_match('/^REFUND-(\d+)$/', $data['reference'], $m)) {
        return [400, 'Invalid refund reference'];
    }

    $conn->begin_transaction();

    $request = dbRow(
        "SELECT r.*, p.gateway_order_code, p.payment_link_id,
                p.currency, p.amount AS paid_amount, p.status AS pay_status
         FROM support_requests r
         JOIN payments p ON p.order_id = r.order_id AND p.provider = 'demo'
         WHERE r.id = ? FOR UPDATE",
        [(int) $m[1]]
    );

    if (!$request) {
        $conn->rollback();
        return [404, 'Refund not found'];
    }

    if ($request['status'] === 'refunded') {
        $conn->rollback();
        return [200, 'Duplicate refund'];
    }

    $already = (int) dbVal(
        "SELECT COALESCE(SUM(refund_amount), 0) FROM support_requests
         WHERE order_id = ? AND status = 'refunded'",
        [(int) $request['order_id']]
    );

    if ($request['status'] !== 'approved' ||
        $request['pay_status'] !== 'paid' ||
        (int) $request['gateway_order_code'] !== $data['orderCode'] ||
        $request['payment_link_id'] !== $data['paymentLinkId'] ||
        $request['currency'] !== $data['currency'] ||
        (int) $request['refund_amount'] !== $data['amount'] ||
        $already + $data['amount'] > (int) $request['paid_amount']) {

        $conn->rollback();
        return [422, 'Refund information mismatch'];
    }

    dbRun(
        "UPDATE support_requests
         SET status = 'refunded', refund_ref = ?, refunded_at = NOW()
         WHERE id = ?",
        [$data['reference'], (int) $request['id']]
    );

    audit(
        'refund_confirmed',
        'request#' . $request['id'],
        'Cổng thanh toán xác nhận hoàn ' . money($data['amount'])
    );

    $conn->commit();

    return [200, 'Refund processed'];
}

// Bieu thuc SQL: san pham oi thuoc phan da hoan tien
function refundedSql()
{
    return "EXISTS (SELECT 1 FROM support_requests rq
        WHERE rq.order_id = oi.order_id AND rq.status = 'refunded'
        AND (rq.seller_id = 0 OR rq.seller_id = oi.seller_id))";
}

// ========================================
// 24. XU LY FORM VA KHUNG TRANG DUNG CHUNG
// ========================================

function csrfField()
{
    return '<input type="hidden" name="csrf_token" value="'
        . e(csrfToken()) . '">';
}

// Chay thao tac trong transaction, bao ket qua roi quay lai trang
function handlePost(callable $action, $back)
{
    global $conn;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    verifyCsrf();

    try {

        $conn->begin_transaction();

        $message = $action(postText('action'));

        if (!is_string($message)) {
            throw new DomainException('Thao tác không hợp lệ.');
        }

        $conn->commit();

        shopMessage($message);

    } catch (DomainException $ex) {

        $conn->rollback();
        shopMessage($ex->getMessage(), true);

    } catch (Throwable $ex) {

        $conn->rollback();
        error_log($ex->getMessage());
        shopMessage('Không thể thực hiện thao tác. Vui lòng thử lại.', true);
    }

    redirect(is_callable($back) ? $back() : $back);
}

function pageStart($title, $description = '', $actions = '')
{
    $pageTitle = $title;

    require_once __DIR__ . '/../../frontend/giao_dien_chung/header.php';

    $message = takeShopMessage();

    echo '<main class="container manage-container"><div class="manage-heading"><div><h1>'
        . e($title) . '</h1>'
        . ($description !== '' ? '<p>' . e($description) . '</p>' : '')
        . '</div>' . $actions . '</div>';

    if ($message) {
        echo '<div class="alert '
            . ($message['error'] ? 'alert-error' : 'alert-success') . '">'
            . e($message['text']) . '</div>';
    }
}

function pageEnd()
{
    echo '</main>';

    require __DIR__ . '/../../frontend/giao_dien_chung/footer.php';
}

function getInt($name)
{
    $value = filter_input(
        INPUT_GET,
        $name,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0]]
    );

    return $value ? (int) $value : 0;
}

function getStr($name)
{
    $value = $_GET[$name] ?? '';

    return is_string($value) ? trim($value) : '';
}

function postInt($name)
{
    $value = filter_var(
        postText($name),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0]]
    );

    return $value === false ? 0 : (int) $value;
}

function pageNumber()
{
    return min(100000, max(1, getInt('page')));
}

// Lay 20 dong moi trang, tra ve [danh sach, con trang sau]
function paginate($sql, array $params = [])
{
    $params[] = (pageNumber() - 1) * 20;

    $rows = dbAll($sql . ' LIMIT 21 OFFSET ?', $params);

    return [array_slice($rows, 0, 20), count($rows) > 20];
}

function pager($hasNext)
{
    $page = pageNumber();

    if ($page === 1 && !$hasNext) {
        return '';
    }

    $link = function ($number, $label) {

        $query = array_merge(
            array_filter($_GET, 'is_string'),
            ['page' => $number]
        );

        return '<a class="btn btn-outline" href="?'
            . e(http_build_query($query)) . '">' . $label . '</a>';
    };

    return '<div class="pagination">'
        . ($page > 1 ? $link($page - 1, 'Trang trước') : '')
        . '<span>Trang ' . $page . '</span>'
        . ($hasNext ? $link($page + 1, 'Trang sau') : '')
        . '</div>';
}

function stars($rating)
{
    $rating = (int) round((float) $rating);

    return '<span class="stars" role="img" aria-label="' . $rating . ' trên 5 sao">'
        . str_repeat('★', $rating)
        . '<i>' . str_repeat('★', 5 - $rating) . '</i></span>';
}

function tag($text, $good)
{
    return '<span class="status-tag '
        . ($good ? 'status-active' : 'status-hidden') . '">'
        . e($text) . '</span>';
}

// Bat nhap lai mat khau truoc thao tac nhay cam
function confirmPassword($user)
{
    $hash = dbVal(
        "SELECT password FROM users WHERE id = ?",
        [(int) $user['id']]
    );

    if (!password_verify((string) ($_POST['confirm'] ?? ''), (string) $hash)) {
        throw new DomainException(
            'Mật khẩu xác nhận của bạn không đúng.'
        );
    }
}

// ========================================
// 25. TU NANG CAP CO SO DU LIEU O LAN CHAY DAU TIEN
// Chi them bang va cot con thieu, khong xoa du lieu.
// ========================================

function tuNangCap()
{
    try {
        if (dbVal("SELECT value FROM settings WHERE name = 'db_version'") === '10') {
            return;
        }
    } catch (mysqli_sql_exception $ex) {
        // Chua co bang settings: day la lan chay dau tien
    }

    require_once __DIR__ . '/../co_so_du_lieu/nangcap.php';

    // Khong cho hai trang nang cap cung luc
    dbVal("SELECT GET_LOCK('qlbanhang_nangcap', 60)");

    try {
        nangCapCSDL();

        // Dien san noi ban tu dia chi da co, chi khi con trong
        foreach (dbAll(
            "SELECT seller_id, address FROM shops WHERE province IS NULL"
        ) as $shop) {
            dbRun(
                "UPDATE shops SET province = ? WHERE seller_id = ?",
                [provinceIn($shop['address']), $shop['seller_id']]
            );
        }

        dbRun(
            "UPDATE settings SET value = ? WHERE name = 'site_province' AND value = ''",
            [provinceIn(dbVal("SELECT value FROM settings WHERE name = 'site_address'"))]
        );
    } finally {
        dbVal("SELECT RELEASE_LOCK('qlbanhang_nangcap')");
    }
}

tuNangCap();