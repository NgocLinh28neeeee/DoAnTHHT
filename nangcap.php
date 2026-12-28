<?php

// ========================================
// NANG CAP CO SO DU LIEU (MIGRATION)
// Chay lai nhieu lan van an toan:
// chi them bang/cot con thieu, khong xoa du lieu.
// ========================================

if (!defined('QLBANHANG_NO_SESSION')) {
    define('QLBANHANG_NO_SESSION', true);
}

require_once __DIR__ . '/ketnoi.php';

function ncCo($sql, $a, $b)
{
    global $conn;

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ss', $a, $b);
    $stmt->execute();

    return $stmt->get_result()->num_rows > 0;
}

function ncThemCot($table, $column, $definition)
{
    global $conn;

    $exists = ncCo(
        "SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = ? AND COLUMN_NAME = ?",
        $table,
        $column
    );

    if (!$exists) {
        $conn->query("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        return 1;
    }

    return 0;
}

function nangCapCSDL()
{
    global $conn;

    $end = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $id = 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    $time = 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP';

    $tables = [

        // ---- Cac bang web dang dung (chi tao neu may chua co) ----

        'cart_items' => "$id, user_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL DEFAULT 1,
            UNIQUE KEY uq_cart (user_id, product_id)",

        'favorites' => "$id, user_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED NOT NULL, created_at $time,
            UNIQUE KEY uq_favorite (user_id, product_id)",

        'vouchers' => "$id, code VARCHAR(50) NOT NULL UNIQUE,
            discount_type ENUM('percent','fixed') NOT NULL,
            discount_value DECIMAL(14,0) UNSIGNED NOT NULL,
            min_order DECIMAL(14,0) UNSIGNED NOT NULL DEFAULT 0,
            max_discount DECIMAL(14,0) UNSIGNED DEFAULT NULL,
            usage_limit INT UNSIGNED NOT NULL DEFAULT 1,
            used_count INT UNSIGNED NOT NULL DEFAULT 0,
            start_date DATE NOT NULL, end_date DATE NOT NULL,
            status TINYINT(1) NOT NULL DEFAULT 1, created_at $time",

        'orders' => "$id, order_code VARCHAR(50) NOT NULL UNIQUE,
            user_id INT UNSIGNED NOT NULL, receiver_name VARCHAR(150) NOT NULL,
            receiver_phone VARCHAR(20) NOT NULL, receiver_address VARCHAR(255) NOT NULL,
            note VARCHAR(500), subtotal DECIMAL(14,0) NOT NULL,
            shipping_fee DECIMAL(14,0) NOT NULL DEFAULT 0,
            discount_amount DECIMAL(14,0) NOT NULL DEFAULT 0,
            total DECIMAL(14,0) NOT NULL, voucher_id INT UNSIGNED DEFAULT NULL,
            voucher_code VARCHAR(50) DEFAULT NULL,
            payment_method ENUM('cod','online') NOT NULL DEFAULT 'cod',
            payment_status ENUM('unpaid','paid','failed') NOT NULL DEFAULT 'unpaid',
            status ENUM('pending','confirmed','shipping','completed','cancelled')
                NOT NULL DEFAULT 'pending',
            created_at $time, KEY idx_order_user (user_id)",

        'order_items' => "$id, order_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED NOT NULL, seller_id INT UNSIGNED DEFAULT NULL,
            product_name VARCHAR(255) NOT NULL, sku VARCHAR(50), image VARCHAR(255),
            price DECIMAL(14,0) NOT NULL, quantity INT UNSIGNED NOT NULL,
            line_total DECIMAL(14,0) NOT NULL,
            KEY idx_item_order (order_id), KEY idx_item_seller (seller_id)",

        'payments' => "$id, order_id INT UNSIGNED NOT NULL UNIQUE,
            provider VARCHAR(20) NOT NULL, gateway_order_code BIGINT UNSIGNED NOT NULL,
            payment_link_id VARCHAR(64) NOT NULL, amount DECIMAL(14,0) NOT NULL,
            currency CHAR(3) NOT NULL DEFAULT 'VND',
            status ENUM('pending','paid','failed','cancelled','expired')
                NOT NULL DEFAULT 'pending',
            expires_at BIGINT NOT NULL, transaction_ref VARCHAR(120) DEFAULT NULL,
            paid_at DATETIME DEFAULT NULL, created_at $time",

        'payment_events' => "$id, payment_id INT UNSIGNED NOT NULL,
            event_key VARCHAR(120) NOT NULL, event_type VARCHAR(40) NOT NULL,
            amount DECIMAL(14,0) NOT NULL, signature_valid TINYINT(1) NOT NULL,
            result VARCHAR(20) NOT NULL, payload TEXT, created_at $time,
            UNIQUE KEY uq_event (payment_id, event_key)",

        'seller_requests' => "$id, user_id INT UNSIGNED NOT NULL UNIQUE,
            shop_name VARCHAR(150) NOT NULL, shop_description TEXT,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            admin_note VARCHAR(500) DEFAULT NULL, reviewed_by INT UNSIGNED DEFAULT NULL,
            reviewed_at DATETIME DEFAULT NULL, created_at $time",

        // ---- Cac bang moi cho he thong phan quyen ----

        'shops' => "seller_id INT UNSIGNED PRIMARY KEY, name VARCHAR(150) NOT NULL,
            description TEXT, logo VARCHAR(255) DEFAULT NULL,
            phone VARCHAR(20) DEFAULT NULL, email VARCHAR(150) DEFAULT NULL,
            address VARCHAR(255) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            violation_note VARCHAR(500) DEFAULT NULL, created_at $time",

        'product_variants' => "$id, product_id INT UNSIGNED NOT NULL,
            name VARCHAR(100) NOT NULL, stock INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_variant (product_id, name)",

        // Anh phu cua san pham, ngoai anh dai dien
        'product_images' => "$id, product_id INT UNSIGNED NOT NULL,
            image VARCHAR(255) NOT NULL, created_at $time,
            KEY idx_image_product (product_id)",

        'stock_logs' => "$id, product_id INT UNSIGNED NOT NULL,
            variant_id INT UNSIGNED NOT NULL DEFAULT 0, user_id INT UNSIGNED DEFAULT NULL,
            change_qty INT NOT NULL, stock_after INT UNSIGNED NOT NULL,
            reason VARCHAR(255) NOT NULL, created_at $time,
            KEY idx_stock_product (product_id)",

        'order_fulfilments' => "$id, order_id INT UNSIGNED NOT NULL,
            seller_id INT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            carrier VARCHAR(100) DEFAULT NULL, tracking_code VARCHAR(100) DEFAULT NULL,
            received_at DATETIME DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fulfilment (order_id, seller_id),
            KEY idx_fulfilment_seller (seller_id)",

        'support_requests' => "$id, order_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL, seller_id INT UNSIGNED NOT NULL DEFAULT 0,
            type VARCHAR(20) NOT NULL, reason VARCHAR(1000) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            seller_note VARCHAR(500) DEFAULT NULL, admin_note VARCHAR(500) DEFAULT NULL,
            refund_amount DECIMAL(14,0) NOT NULL DEFAULT 0,
            refund_ref VARCHAR(120) DEFAULT NULL, refunded_at DATETIME DEFAULT NULL,
            handled_by INT UNSIGNED DEFAULT NULL, created_at $time,
            KEY idx_request_order (order_id), KEY idx_request_user (user_id)",

        'reviews' => "$id, product_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL, rating TINYINT UNSIGNED NOT NULL,
            comment VARCHAR(1000) NOT NULL, reply VARCHAR(1000) DEFAULT NULL,
            replied_at DATETIME DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'visible',
            hidden_reason VARCHAR(255) DEFAULT NULL, created_at $time,
            UNIQUE KEY uq_review (user_id, product_id), KEY idx_review_product (product_id)",

        'review_reports' => "$id, review_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL, reason VARCHAR(500) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open', created_at $time,
            UNIQUE KEY uq_report (review_id, user_id)",

        'addresses' => "$id, user_id INT UNSIGNED NOT NULL,
            receiver_name VARCHAR(150) NOT NULL, phone VARCHAR(20) NOT NULL,
            address VARCHAR(255) NOT NULL, is_default TINYINT(1) NOT NULL DEFAULT 0,
            KEY idx_address_user (user_id)",

        'voucher_saves' => "user_id INT UNSIGNED NOT NULL,
            voucher_id INT UNSIGNED NOT NULL, created_at $time,
            PRIMARY KEY (user_id, voucher_id)",

        // Vi dien tu: so du hien tai va so ghi tung lan cong, tru
        'wallets' => "user_id INT UNSIGNED PRIMARY KEY,
            balance BIGINT UNSIGNED NOT NULL DEFAULT 0",

        'wallet_logs' => "$id, user_id INT UNSIGNED NOT NULL,
            amount BIGINT NOT NULL, balance_after BIGINT UNSIGNED NOT NULL,
            order_id INT UNSIGNED DEFAULT NULL, ref VARCHAR(60) NOT NULL UNIQUE,
            note VARCHAR(255) NOT NULL, created_at $time,
            KEY idx_wallet_user (user_id)",

        'password_resets' => "$id, user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) DEFAULT NULL, expires_at BIGINT NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'requested', created_at $time,
            KEY idx_reset_user (user_id)",

        'settings' => "name VARCHAR(60) PRIMARY KEY, value TEXT NOT NULL",

        'audit_logs' => "$id, actor_id INT UNSIGNED DEFAULT NULL,
            actor_name VARCHAR(150) NOT NULL, actor_role VARCHAR(20) NOT NULL,
            action VARCHAR(60) NOT NULL, target VARCHAR(100) NOT NULL,
            detail VARCHAR(1000) NOT NULL DEFAULT '', ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at $time, KEY idx_audit_action (action)"
    ];

    $log = [];

    foreach ($tables as $name => $columns) {

        $had = ncCo(
            "SELECT 1 FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND ? <> ''",
            $name,
            'x'
        );

        $conn->query("CREATE TABLE IF NOT EXISTS `$name` ($columns)$end");

        if (!$had) {
            $log[] = "Đã tạo bảng $name";
        }
    }

    // ---- Them cot vao bang cu ----

    $columns = [
        ['users', 'deleted_at', 'DATETIME DEFAULT NULL'],
        ['categories', 'parent_id', 'INT UNSIGNED DEFAULT NULL'],
        ['products', 'approval', "VARCHAR(20) NOT NULL DEFAULT 'approved'"],
        ['products', 'approval_note', 'VARCHAR(500) DEFAULT NULL'],
        ['cart_items', 'variant_id', 'INT UNSIGNED NOT NULL DEFAULT 0'],
        ['order_items', 'variant_id', 'INT UNSIGNED NOT NULL DEFAULT 0'],
        ['orders', 'shipping_method', "VARCHAR(20) NOT NULL DEFAULT 'standard'"],
        ['order_fulfilments', 'received_at', 'DATETIME DEFAULT NULL'],
        ['vouchers', 'seller_id', 'INT UNSIGNED DEFAULT NULL'],
        ['cart_items', 'selected', 'TINYINT(1) NOT NULL DEFAULT 1'],
        ['product_variants', 'image', 'VARCHAR(255) DEFAULT NULL'],
        // Gia rieng cua phan loai; NULL la ban theo gia chung cua san pham
        ['product_variants', 'price', 'INT UNSIGNED DEFAULT NULL'],
        ['products', 'brand', 'VARCHAR(80) DEFAULT NULL'],
        ['products', 'item_condition', "VARCHAR(10) NOT NULL DEFAULT 'new'"],
        ['shops', 'province', 'VARCHAR(60) DEFAULT NULL'],
        ['addresses', 'province', 'VARCHAR(60) DEFAULT NULL'],
        ['addresses', 'ward', 'VARCHAR(80) DEFAULT NULL'],
        ['addresses', 'detail', 'VARCHAR(150) DEFAULT NULL'],
        ['addresses', 'kind', 'VARCHAR(10) DEFAULT NULL']
    ];

    foreach ($columns as $c) {
        if (ncThemCot($c[0], $c[1], $c[2])) {
            $log[] = "Đã thêm cột {$c[0]}.{$c[1]}";
        }
    }

    // ---- Gio hang: cho phep nhieu phan loai cua mot san pham ----

    $indexes = $conn->query(
        "SELECT INDEX_NAME AS ten,
                GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cot
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
         AND TABLE_NAME = 'cart_items' AND NON_UNIQUE = 0
         AND INDEX_NAME <> 'PRIMARY'
         GROUP BY INDEX_NAME"
    )->fetch_all(MYSQLI_ASSOC);

    $hasNew = false;
    $old = [];

    foreach ($indexes as $index) {

        if ($index['cot'] === 'user_id,product_id,variant_id') {
            $hasNew = true;
        } elseif (in_array(
            $index['cot'],
            ['user_id,product_id', 'product_id,user_id'],
            true
        )) {
            $old[] = $index['ten'];
        }
    }

    if (!$hasNew) {
        $conn->query(
            "ALTER TABLE cart_items
             ADD UNIQUE KEY uq_cart_variant (user_id, product_id, variant_id),
             ADD KEY idx_cart_product (product_id)"
        );
    }

    foreach ($old as $name) {
        $conn->query("ALTER TABLE cart_items DROP INDEX `$name`");
        $log[] = 'Đã nâng cấp khóa giỏ hàng cho phân loại sản phẩm';
    }

    // Yeu cau ban hang da duoc Admin duyet ma tai khoan van la khach
    // (du lieu tu ban cu hoac sua tay): cap lai quyen nguoi ban.
    // Tai khoan bi thu hoi quyen co yeu cau 'rejected' nen khong bi dung toi.
    $conn->query(
        "UPDATE users u JOIN seller_requests r ON r.user_id = u.id
         SET u.role = 'seller'
         WHERE r.status = 'approved' AND u.role = 'customer'
         AND u.status = 1 AND u.deleted_at IS NULL"
    );

    // ---- Chuyen du lieu cu sang bang moi ----

    $conn->query(
        "INSERT IGNORE INTO shops (seller_id, name, description, phone, email, address)
         SELECT u.id, COALESCE(r.shop_name, u.fullname), r.shop_description,
                u.phone, u.email, u.address
         FROM users u LEFT JOIN seller_requests r ON r.user_id = u.id
         WHERE u.role = 'seller'"
    );

    $conn->query(
        "INSERT IGNORE INTO order_fulfilments (order_id, seller_id, status)
         SELECT DISTINCT o.id, COALESCE(oi.seller_id, 0), o.status
         FROM orders o JOIN order_items oi ON oi.order_id = o.id"
    );

    // Don da hoan thanh tu truoc thi coi nhu khach da nhan hang
    $conn->query(
        "UPDATE order_fulfilments f JOIN orders o ON o.id = f.order_id
         SET f.received_at = f.updated_at, f.updated_at = f.updated_at
         WHERE o.status = 'completed' AND f.status = 'completed'
         AND f.received_at IS NULL"
    );

    $settings = [
        'site_name' => 'qlbanhang',
        'site_phone' => '',
        'site_email' => '',
        'site_address' => '',
        'site_province' => '',
        'ship_fee' => '30000',
        'ship_express' => '50000',
        'ship_free_min' => '500000',
        'pay_cod' => '1',
        'pay_online' => '1',
        'moderate_products' => '1',
        'seller_voucher' => '1',
        'return_days' => '15',
        'policy' => "Khách hàng được hủy đơn khi người bán chưa giao hàng.\n"
            . "Yêu cầu đổi trả được tiếp nhận trong thời hạn quy định sau khi đơn hoàn thành.\n"
            . "Tiền hoàn được trả theo đúng phương thức đã thanh toán."
    ];

    $stmt = $conn->prepare(
        "INSERT IGNORE INTO settings (name, value) VALUES (?, ?)"
    );

    foreach ($settings as $name => $value) {
        $stmt->bind_param('ss', $name, $value);
        $stmt->execute();
    }

    // Ban 6: thoi han doi tra tu 7 ngay len 15 ngay.
    // Chi doi mot lan, va chi khi dang de muc cu; so Admin tu dat thi giu nguyen.
    $conn->query(
        "UPDATE settings SET value = '15'
         WHERE name = 'return_days' AND value = '7'
         AND (SELECT v FROM (SELECT MAX(CAST(value AS UNSIGNED)) AS v
            FROM settings WHERE name = 'db_version') AS old) < 6"
    );

    $conn->query(
        "INSERT INTO settings (name, value) VALUES ('db_version', '10')
         ON DUPLICATE KEY UPDATE value = '10'"
    );

    return $log ?: ['Cơ sở dữ liệu đã ở phiên bản mới nhất'];
}

// Chay truc tiep file nay
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {

    if (PHP_SAPI !== 'cli' &&
        !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {

        http_response_code(403);
        exit('Chỉ được chạy trên máy chủ cục bộ.');
    }

    if (PHP_SAPI !== 'cli') {
        header('Content-Type: text/plain; charset=utf-8');
    }

    echo implode("\n", nangCapCSDL()) . "\n";
}