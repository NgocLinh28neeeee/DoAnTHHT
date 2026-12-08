<?php

require_once __DIR__ . '/ketnoi.php';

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
        is_file(__DIR__ . '/images/' . $filename)) {

        return url(
            'images/' . rawurlencode($filename)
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

        http_response_code(403);
        exit('Yêu cầu không hợp lệ.');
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
                phone, address, role, status
         FROM users
         WHERE id = ? AND status = 1"
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    $user = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }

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
        redirect('login.php');
    }

    return $user;
}

function requireRole($role)
{
    $user = requireLogin();

    if ($user['role'] !== $role) {
        http_response_code(403);

        exit(
            'Bạn không có quyền truy cập trang này.'
        );
    }

    return $user;
}

function redirectByRole($role)
{
    switch ($role) {

        case 'admin':
            redirect('admin/index.php');
            break;

        case 'seller':
            redirect('seller/index.php');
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

    $destination = __DIR__
        . '/images/'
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

function shippingFee($subtotal)
{
    return $subtotal >= 500000 ? 0 : 30000;
}

function calculateVoucher(
    $code,
    $subtotal,
    $lock = false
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
            $subtotal * ($voucher['discount_value'] / 100)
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
    $lock = false
) {
    global $conn;

    $sql = "SELECT
                p.id AS product_id,
                p.seller_id,
                p.name,
                p.sku,
                p.image,
                p.price,
                p.stock,
                p.status,
                c.status AS category_status,
                ci.quantity
            FROM cart_items ci
            JOIN products p
                ON p.id = ci.product_id
            JOIN categories c
                ON c.id = p.category_id
            WHERE ci.user_id = ?
            ORDER BY p.id ASC";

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
            'Giỏ hàng của bạn đang trống.'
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
        $code, $subtotal, $lock
    );

    $shipping = shippingFee($subtotal);

    $total = $subtotal
        + $shipping
        - $voucher['discount'];

    return [
        'items' => $items,
        'subtotal' => $subtotal,
        'shipping' => $shipping,
        'voucher_id' => $voucher['id'],
        'voucher_code' => $voucher['code'],
        'discount' => $voucher['discount'],
        'total' => $total
    ];
}

function checkoutSignature($quote)
{
    $data = [

        'items' => array_map(function ($item) {

            return [
                (int) $item['product_id'],
                (int) $item['quantity'],
                (int) $item['price']
            ];

        }, $quote['items']),

        'voucher_id' => $quote['voucher_id'],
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
    $path = dirname(__DIR__, 2)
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

    // Lay danh sach san pham can hoan kho
    $stmt = $conn->prepare(
        "SELECT product_id, quantity
         FROM order_items
         WHERE order_id = ?
         ORDER BY product_id"
    );

    $stmt->bind_param('i', $orderId);
    $stmt->execute();

    $items = $stmt->get_result()
                  ->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    if (!$items) {

        throw new DomainException(
            'Không tìm thấy chi tiết đơn hàng.'
        );
    }

    // Hoan lai ton kho
    $stmt = $conn->prepare(
        "UPDATE products
         SET stock = stock + ?
         WHERE id = ?"
    );

    foreach ($items as $item) {

        $qty = (int) $item['quantity'];
        $productId = (int) $item['product_id'];

        $stmt->bind_param(
            'ii', $qty, $productId
        );

        $stmt->execute();

        if ($stmt->affected_rows !== 1) {

            throw new DomainException(
                'Không thể hoàn lại tồn kho.'
            );
        }
    }

    $stmt->close();

    // Hoan lai luot su dung voucher
    if ($order['voucher_id'] !== null) {

        $voucherId = (int) $order['voucher_id'];

        $stmt = $conn->prepare(
            "UPDATE vouchers
             SET used_count = used_count - 1
             WHERE id = ?
             AND used_count > 0"
        );

        $stmt->bind_param('i', $voucherId);

        $stmt->execute();

        if ($stmt->affected_rows !== 1) {

            throw new DomainException(
                'Không thể hoàn lượt voucher.'
            );
        }

        $stmt->close();
    }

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

    $payload = json_encode([
        'data' => $data,
        'signature' => demoSign($data)
    ], JSON_THROW_ON_ERROR);

    // Dia chi webhook cuc bo
    $endpoint =
        'http://127.0.0.1/qlbanhang/webhook.php';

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
             AND role = 'customer'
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
                oi.quantity,
                p.name,
                p.stock,
                p.status,
                c.status AS category_status,
                COALESCE(ci.quantity, 0) AS cart_qty

             FROM order_items oi

             JOIN products p
                ON p.id = oi.product_id

             JOIN categories c
                ON c.id = p.category_id

             LEFT JOIN cart_items ci
                ON ci.product_id = p.id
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
                quantity
            )
            VALUES (?, ?, ?)

            ON DUPLICATE KEY UPDATE
            quantity = VALUES(quantity)"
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

            $stmt->bind_param(
                'iii',
                $userId,
                $productId,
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