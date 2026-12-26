<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================================
// DOANH THU CUA NGUOI BAN: mo bang ?trang=thongke
// ========================================================

if (getStr('trang') === 'thongke') {

// Doanh thu chi cua Seller dang dang nhap; khong nhan ma Seller tu URL
$seller = requireRole('seller');
$sellerId = (int) $seller['id'];

$periods = [
    'day' => ['%d/%m/%Y', 'INTERVAL 29 DAY', '30 ngày gần nhất'],
    'month' => ['%m/%Y', 'INTERVAL 11 MONTH', '12 tháng gần nhất'],
    'year' => ['%Y', 'INTERVAL 4 YEAR', '5 năm gần nhất']
];

$period = isset($periods[getStr('period')]) ? getStr('period') : 'day';
[$format, $interval, $label] = $periods[$period];

$from = [
    'day' => "CURDATE() - $interval",
    'month' => "DATE_FORMAT(CURDATE() - $interval, '%Y-%m-01')",
    'year' => "DATE_FORMAT(CURDATE() - $interval, '%Y-01-01')"
][$period];

$sold = "FROM order_items oi JOIN orders o ON o.id = oi.order_id
    WHERE oi.seller_id = ? AND o.status = 'completed'
    AND o.payment_status = 'paid' AND NOT " . refundedSql() . "
    AND o.created_at >= $from";

$total = dbRow(
    "SELECT COALESCE(SUM(oi.line_total), 0) AS revenue,
            COALESCE(SUM(oi.quantity), 0) AS quantity,
            COUNT(DISTINCT o.id) AS orders $sold",
    [$sellerId]
);

$rows = dbAll(
    "SELECT DATE_FORMAT(o.created_at, '$format') AS label,
            SUM(oi.line_total) AS revenue, COUNT(DISTINCT o.id) AS orders $sold
     GROUP BY label ORDER BY MIN(o.created_at) DESC",
    [$sellerId]
);

$top = dbAll(
    "SELECT oi.product_id, MAX(oi.product_name) AS name,
            SUM(oi.quantity) AS quantity, SUM(oi.line_total) AS revenue $sold
     GROUP BY oi.product_id ORDER BY quantity DESC LIMIT 10",
    [$sellerId]
);

$statuses = array_column(dbAll(
    "SELECT status, COUNT(*) AS total FROM order_fulfilments
     WHERE seller_id = ? GROUP BY status",
    [$sellerId]
), 'total', 'status');

$highest = max(1, ...array_map('intval', array_column($rows, 'revenue') ?: [1]));

pageStart(
    'Doanh thu cửa hàng',
    $label . '. Chỉ tính đơn hoàn thành, đã thanh toán và chưa hoàn tiền.'
);
?>

<div class="product-filters">
    <?php foreach (['day' => 'Theo ngày', 'month' => 'Theo tháng', 'year' => 'Theo năm'] as $k => $text): ?>
        <a href="?trang=thongke&amp;period=<?= $k ?>" class="<?= $period === $k ? 'active' : '' ?>"><?= $text ?></a>
    <?php endforeach; ?>
</div>

<div class="manage-stats">
    <div><span>Tiền hàng đã bán</span><strong><?= money($total['revenue']) ?></strong></div>
    <div><span>Đơn hoàn thành</span><strong><?= (int) $total['orders'] ?></strong></div>
    <div><span>Sản phẩm đã bán</span><strong><?= (int) $total['quantity'] ?></strong></div>
</div>

<section class="manage-panel">
    <h2>Theo thời gian</h2>
    <?php foreach ($rows as $r): ?>
        <div class="bar-row">
            <span><?= e($r['label']) ?></span>
            <i style="--w: <?= round($r['revenue'] / $highest * 100, 1) ?>%"></i>
            <strong><?= money($r['revenue']) ?></strong>
            <small><?= (int) $r['orders'] ?> đơn</small>
        </div>
    <?php endforeach; ?>
    <?php if (!$rows): ?><p>Chưa có doanh thu trong khoảng thời gian này.</p><?php endif; ?>
</section>

<section class="manage-panel">
    <h2>Sản phẩm bán chạy</h2>
    <div class="table-wrap"><table class="manage-table">
        <thead><tr><th>Sản phẩm</th><th>Đã bán</th><th>Tiền hàng</th></tr></thead>
        <tbody>
        <?php foreach ($top as $t): ?>
            <tr><td><?= e($t['name']) ?></td><td><?= (int) $t['quantity'] ?></td>
                <td class="table-price"><?= money($t['revenue']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$top): ?><tr><td colspan="3">Chưa có dữ liệu.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>

<section class="manage-panel">
    <h2>Đơn hàng theo trạng thái</h2>
    <?php foreach (['pending', 'confirmed', 'shipping', 'completed', 'cancelled'] as $s): ?>
        <p><span class="order-status status-<?= $s ?>"><?= e(orderStatusText($s)) ?></span>
            <strong><?= (int) ($statuses[$s] ?? 0) ?></strong></p>
    <?php endforeach; ?>
</section>

<?php
    pageEnd();
    exit;
}

// ========================================================
// TRANG CHINH
// ========================================================

// ========================================
// 1. KIEM TRA QUYEN TRUY CAP
// ========================================

$seller = requireRole('seller');

$sellerId = (int) $seller['id'];

$pageTitle = 'Kênh người bán';

// ========================================
// 2. THONG KE SAN PHAM
// ========================================

$stmt = $conn->prepare(
    "SELECT

        COUNT(*) AS total_products,

        COALESCE(SUM(
            CASE WHEN status = 1
                THEN 1 ELSE 0
            END
        ), 0) AS active_products,

        COALESCE(SUM(
            CASE WHEN stock = 0
                THEN 1 ELSE 0
            END
        ), 0) AS out_of_stock

     FROM products

     WHERE seller_id = ?"
);

$stmt->bind_param('i', $sellerId);

$stmt->execute();

$products = $stmt->get_result()->fetch_assoc();

$stmt->close();

// ========================================
// 3. THONG KE DON HANG
// ========================================

$stmt = $conn->prepare(
    "SELECT

        COUNT(DISTINCT o.id)
            AS total_orders,

        COUNT(DISTINCT CASE

            WHEN o.status = 'completed'

            AND o.payment_status = 'paid'

                AND NOT " . refundedSql() . "

            THEN o.id

        END) AS completed_orders,

        COALESCE(SUM(

            CASE

                WHEN o.status = 'completed'

                AND o.payment_status = 'paid'

                AND NOT " . refundedSql() . "

                THEN oi.quantity

                ELSE 0

            END

        ), 0) AS sold_quantity,

        COALESCE(SUM(

            CASE

                WHEN o.status = 'completed'

                AND o.payment_status = 'paid'

                AND NOT " . refundedSql() . "

                THEN oi.line_total

                ELSE 0

            END

        ), 0) AS gross_value

     FROM order_items oi

     JOIN orders o

        ON o.id = oi.order_id

     WHERE oi.seller_id = ?"
);

$stmt->bind_param('i', $sellerId);

$stmt->execute();

$orders = $stmt->get_result()->fetch_assoc();

$stmt->close();

// ========================================
// 4. HIEN THI GIAO DIEN
// ========================================

require __DIR__ . '/../giao_dien_chung/header.php';

?>

<main class="container">

    <section class="section">

        <span class="eyebrow">

            SELLER CENTER

        </span>

        <h1>

            Xin chào, <?= e($seller['fullname']) ?>

        </h1>

        <p>

            Chào mừng bạn đến với kênh người bán.

        </p>

        <?php
        $shop = shopOf($sellerId);

        $todo = [
            ['frontend/seller/donhang.php?status=pending', 'đơn chờ xác nhận', dbVal(
                "SELECT COUNT(*) FROM order_fulfilments f
                 JOIN orders o ON o.id = f.order_id
                 WHERE f.seller_id = ? AND f.status = 'pending'
                 AND (o.payment_method = 'cod' OR o.payment_status = 'paid')",
                [$sellerId])],
            ['frontend/products/quanlysanpham.php?trang=tonkho&filter=low', 'sản phẩm sắp hết hàng', dbVal(
                "SELECT COUNT(*) FROM products
                 WHERE seller_id = ? AND stock BETWEEN 1 AND 5", [$sellerId])],
            ['frontend/products/quanlysanpham.php?approval=pending', 'sản phẩm chờ duyệt', dbVal(
                "SELECT COUNT(*) FROM products
                 WHERE seller_id = ? AND approval = 'pending'", [$sellerId])],
            ['frontend/seller/danhgia.php', 'đánh giá chưa phản hồi', dbVal(
                "SELECT COUNT(*) FROM reviews r
                 JOIN products p ON p.id = r.product_id
                 WHERE p.seller_id = ? AND r.reply IS NULL
                 AND r.status = 'visible'", [$sellerId])]
        ];
        ?>

        <?php if ($shop['status'] !== 'active'): ?>
            <div class="alert alert-error">
                Cửa hàng đang bị tạm đình chỉ:
                <?= e($shop['violation_note']) ?>
            </div>
        <?php endif; ?>

        <div class="todo-list">
            <?php foreach ($todo as [$path, $label, $count]): ?>
                <a class="<?= $count > 0 ? 'has-work' : '' ?>"
                   href="<?= url($path) ?>">
                    <strong><?= (int) $count ?></strong> <?= $label ?>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- THONG KE -->

        <div class="dashboard-grid">

            <!-- TONG SAN PHAM -->

            <div class="dashboard-card">

                <i class="fa-solid fa-box"></i>

                <span>

                    Sản phẩm của tôi

                </span>

                <h2>

                    <?= (int) $products['total_products'] ?>

                </h2>

            </div>

            <!-- SAN PHAM DANG BAN -->

            <div class="dashboard-card">

                <i class="fa-solid fa-circle-check"></i>

                <span>

                    Đang kinh doanh

                </span>

                <h2>

                    <?= (int) $products['active_products'] ?>

                </h2>

            </div>

            <!-- SAN PHAM HET HANG -->

            <div class="dashboard-card">

                <i class="fa-solid fa-box-open"></i>

                <span>

                    Sản phẩm hết hàng

                </span>

                <h2>

                    <?= (int) $products['out_of_stock'] ?>

                </h2>

            </div>

            <!-- TONG DON HANG -->

            <div class="dashboard-card">

                <i class="fa-solid fa-receipt"></i>

                <span>

                    Tổng đơn hàng (mọi trạng thái)

                </span>

                <h2>

                    <?= (int) $orders['total_orders'] ?>

                </h2>

            </div>

            <!-- DON HANG HOAN THANH -->

            <div class="dashboard-card">

                <i class="fa-solid fa-check-double"></i>

                <span>

                    Đơn hoàn tất và đã thanh toán

                </span>

                <h2>

                    <?= (int) $orders['completed_orders'] ?>

                </h2>

            </div>

            <!-- SO LUONG SAN PHAM DA BAN -->

            <div class="dashboard-card">

                <i class="fa-solid fa-bag-shopping"></i>

                <span>

                    Số lượng đã bán (đơn hoàn tất)

                </span>

                <h2>

                    <?= (int) $orders['sold_quantity'] ?>

                </h2>

            </div>

            <!-- GIA TRI HANG DA BAN -->

            <div class="dashboard-card">

                <i class="fa-solid fa-chart-line"></i>

                <span>

                    Giá trị hàng hoàn tất (gộp)

                </span>

                <h2>

                    <?= money($orders['gross_value']) ?>

                </h2>

            </div>

        </div>

        <p>

            Giá trị hàng hoàn tất chưa phân bổ voucher,
            phí vận chuyển hoặc phí sàn; bao gồm
            giao dịch Demo, không phải tiền thực nhận.

        </p>

    </section>

</main>

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>
