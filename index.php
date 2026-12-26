<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================================
// THONG KE BAN HANG: mo bang ?trang=thongke
// ========================================================

if (getStr('trang') === 'thongke') {

$admin = requireRole('admin');

$pageTitle = 'Thống kê bán hàng';

// ========================================
// 1. CHON KHOANG THOI GIAN
// ========================================

$period = $_GET['period'] ?? 'day';

if (!in_array($period, ['day', 'month', 'year', 'custom'], true)) {
    $period = 'day';
}

$from = DateTimeImmutable::createFromFormat('!Y-m-d', getStr('from'));
$to = DateTimeImmutable::createFromFormat('!Y-m-d', getStr('to'));

// Khoang ngay tu chon phai hop le va toi da 5 nam
if ($period === 'custom' &&
    (!$from || !$to || $to < $from || $from->diff($to)->days > 1830)) {
    $period = 'day';
}

$today = new DateTimeImmutable('today');

switch ($period) {

    case 'custom':

        $start = $from;
        $end = $to->modify('+1 day');

        $byDay = $from->diff($to)->days <= 62;

        $step = $byDay ? '+1 day' : '+1 month';
        $format = $byDay ? '%Y-%m-%d' : '%Y-%m';
        $phpFormat = $byDay ? 'Y-m-d' : 'Y-m';
        $labelFormat = $byDay ? 'd/m' : 'm/Y';
        $periodLabel = 'Từ ' . $from->format('d/m/Y')
            . ' đến ' . $to->format('d/m/Y');

        break;

    case 'month':

        $start = $today
            ->modify('first day of this month')
            ->modify('-11 months');

        $end = $today
            ->modify('first day of next month');

        $step = '+1 month';
        $format = '%Y-%m';
        $phpFormat = 'Y-m';
        $labelFormat = 'm/Y';
        $periodLabel = '12 tháng gần nhất';

        break;

    case 'year':

        $start = $today
            ->setDate((int) $today->format('Y') - 4, 1, 1);

        $end = $today
            ->setDate((int) $today->format('Y') + 1, 1, 1);

        $step = '+1 year';
        $format = '%Y';
        $phpFormat = 'Y';
        $labelFormat = 'Y';
        $periodLabel = '5 năm gần nhất';

        break;

    default:

        $start = $today->modify('-6 days');
        $end = $today->modify('+1 day');

        $step = '+1 day';
        $format = '%Y-%m-%d';
        $phpFormat = 'Y-m-d';
        $labelFormat = 'd/m';
        $periodLabel = '7 ngày gần nhất';

        break;
}

$startDate = $start->format('Y-m-d H:i:s');
$endDate = $end->format('Y-m-d H:i:s');

// ========================================
// 2. DIEU KIEN DON HANG HOP LE
// ========================================

$eligible = "
    o.payment_status = 'paid'
    AND o.status <> 'cancelled'
    AND (
        (
            o.payment_method = 'cod'
            AND o.status = 'completed'
        )
        OR
        (
            o.payment_method = 'online'
            AND p.provider = 'demo'
            AND p.status = 'paid'
            AND p.currency = 'VND'
            AND p.amount = o.total
            AND p.paid_at IS NOT NULL
            AND p.transaction_ref IS NOT NULL
        )
    )
";

// ========================================
// 3. THONG KE THEO THOI GIAN
// ========================================

$stmt = $conn->prepare(
    "SELECT
        DATE_FORMAT(o.created_at, ?) AS period_key,

        SUM(CASE
            WHEN o.payment_method = 'cod'
            THEN o.total ELSE 0
        END) AS cod_total,

        SUM(CASE
            WHEN o.payment_method = 'online'
            THEN o.total ELSE 0
        END) AS demo_total,

        COUNT(*) AS order_count

     FROM orders o
     LEFT JOIN payments p ON p.order_id = o.id

     WHERE $eligible
       AND o.created_at >= ?
       AND o.created_at < ?

     GROUP BY period_key
     ORDER BY period_key"
);

$stmt->bind_param(
    'sss',
    $format,
    $startDate,
    $endDate
);

$stmt->execute();

$rows = $stmt->get_result()
             ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Chuyen du lieu thanh mang theo moc thoi gian
$lookup = [];

foreach ($rows as $row) {
    $lookup[$row['period_key']] = $row;
}

$chart = [];

$codTotal = 0;
$demoTotal = 0;
$validOrders = 0;
$maxAmount = 1;

$firstPoint = $step === '+1 month'
    ? $start->modify('first day of this month')
    : $start;

for ($date = $firstPoint; $date < $end; $date = $date->modify($step)) {

    $key = $date->format($phpFormat);

    $cod = (float) ($lookup[$key]['cod_total'] ?? 0);
    $demo = (float) ($lookup[$key]['demo_total'] ?? 0);
    $count = (int) ($lookup[$key]['order_count'] ?? 0);

    $chart[] = [
        'label' => $date->format($labelFormat),
        'cod' => $cod,
        'demo' => $demo,
        'count' => $count
    ];

    $codTotal += $cod;
    $demoTotal += $demo;
    $validOrders += $count;

    $maxAmount = max($maxAmount, $cod, $demo);
}

// ========================================
// 4. THONG KE SO LUONG DA BAN
// ========================================

$stmt = $conn->prepare(
    "SELECT COALESCE(SUM(oi.quantity), 0)
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     LEFT JOIN payments p ON p.order_id = o.id

     WHERE $eligible
       AND o.status = 'completed'
       AND o.created_at >= ?
       AND o.created_at < ?"
);

$stmt->bind_param(
    'ss', $startDate, $endDate
);

$stmt->execute();

$totalSold = $stmt->get_result()->fetch_row()[0];

$stmt->close();

// ========================================
// 5. TOP 10 SAN PHAM BAN CHAY
// ========================================

$stmt = $conn->prepare(
    "SELECT
        oi.product_id,
        pr.name AS product_name,
        pr.image,
        SUM(oi.quantity) AS total_sold,
        SUM(oi.line_total) AS sales_value

     FROM order_items oi

     JOIN orders o ON o.id = oi.order_id

     JOIN products pr ON pr.id = oi.product_id

     LEFT JOIN payments p ON p.order_id = o.id

     WHERE $eligible
       AND o.status = 'completed'
       AND o.created_at >= ?
       AND o.created_at < ?

     GROUP BY oi.product_id, pr.name, pr.image

     ORDER BY total_sold DESC, oi.product_id ASC

     LIMIT 10"
);

$stmt->bind_param(
    'ss', $startDate, $endDate
);

$stmt->execute();

$topProducts = $stmt->get_result()
                    ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// ========================================
// 6. HIEN THI GIAO DIEN
// ========================================

require __DIR__ . '/../giao_dien_chung/header.php';

?>

<main class="container manage-container">

    <div>


        <!-- NOI DUNG -->

        <div class="manage-content">

            <div class="manage-heading">

                <div>
                    <span class="eyebrow">
                        SALES ANALYTICS
                    </span>

                    <h1>Thống kê bán hàng</h1>

                    <p><?= e($periodLabel) ?></p>
                </div>

                <form method="GET"
                      class="analytics-filter">
        <input type="hidden" name="trang" value="thongke">

                    <select name="period"
                            aria-label="Khoảng thời gian">

                        <option value="day"
                            <?= $period === 'day'
                                ? 'selected' : '' ?>>
                            7 ngày gần nhất
                        </option>

                        <option value="month"
                            <?= $period === 'month'
                                ? 'selected' : '' ?>>
                            12 tháng gần nhất
                        </option>

                        <option value="year"
                            <?= $period === 'year'
                                ? 'selected' : '' ?>>
                            5 năm gần nhất
                        </option>

                        <option value="custom"
                            <?= $period === 'custom'
                                ? 'selected' : '' ?>>
                            Tự chọn ngày
                        </option>

                    </select>

                    <input type="date" name="from" aria-label="Từ ngày"
                           value="<?= e($start->format('Y-m-d')) ?>">

                    <input type="date" name="to" aria-label="Đến ngày"
                           value="<?= e($end->modify('-1 day')->format('Y-m-d')) ?>">

                    <button class="btn btn-primary">
                        Xem thống kê
                    </button>

                </form>

            </div>

            <!-- THE THONG KE -->

            <div class="manage-stats analytics-stats">

                <div>
                    <i class="fa-solid fa-money-bill-wave"></i>
                    <span>Giá trị COD hoàn thành</span>
                    <strong><?= money($codTotal) ?></strong>
                </div>

                <div>
                    <i class="fa-solid fa-wallet"></i>
                    <span>Thanh toán Online Demo</span>
                    <strong><?= money($demoTotal) ?></strong>
                </div>

                <div>
                    <i class="fa-solid fa-bag-shopping"></i>
                    <span>Đơn đã ghi nhận thanh toán</span>
                    <strong><?= $validOrders ?></strong>
                </div>

                <div>
                    <i class="fa-solid fa-box"></i>
                    <span>Số lượng đã giao và thanh toán</span>
                    <strong><?= (int) $totalSold ?></strong>
                </div>

            </div>

            <!-- BIEU DO -->

            <section class="manage-panel">

                <h2>
                    Giá trị đơn hàng theo thời gian
                </h2>

                <p class="analytics-note">
                    Thống kê theo ngày tạo đơn.
                    COD và Online Demo được tính riêng.
                </p>

                <div class="chart-legend">

                    <span>
                        <b class="legend-cod"></b>
                        COD hoàn thành
                    </span>

                    <span>
                        <b class="legend-demo"></b>
                        Online Demo
                    </span>

                </div>

                <div class="sales-chart-scroll">

                    <div class="sales-chart">

                        <?php foreach ($chart as $point): ?>

                            <?php

                            $codHeight = round(
                                $point['cod'] / $maxAmount * 100,
                                2
                            );

                            $demoHeight = round(
                                $point['demo'] / $maxAmount * 100,
                                2
                            );

                            ?>

                            <div class="chart-group">

                                <div class="chart-columns">

                                    <div class="chart-bar bar-cod"
                                         style="--bar-height: <?= e($codHeight) ?>%"
                                         title="<?= e(
                                             'COD: '
                                             . money($point['cod'])
                                         ) ?>">
                                    </div>

                                    <div class="chart-bar bar-demo"
                                         style="--bar-height: <?= e($demoHeight) ?>%"
                                         title="<?= e(
                                             'Demo: '
                                             . money($point['demo'])
                                         ) ?>">
                                    </div>

                                </div>

                                <small>
                                    <?= e($point['label']) ?>
                                </small>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

                <!-- BANG SO LIEU BIEU DO -->

                <details class="chart-details">

                    <summary>Xem số liệu chi tiết</summary>

                    <div class="table-wrap">

                        <table class="manage-table">

                            <thead>
                                <tr>
                                    <th>Thời gian</th>
                                    <th>COD</th>
                                    <th>Online Demo</th>
                                    <th>Số đơn</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($chart as $point): ?>

                                    <tr>
                                        <td>
                                            <?= e($point['label']) ?>
                                        </td>
                                        <td>
                                            <?= money($point['cod']) ?>
                                        </td>
                                        <td>
                                            <?= money($point['demo']) ?>
                                        </td>
                                        <td>
                                            <?= $point['count'] ?>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                </details>

            </section>

            <!-- DOANH THU THEO NGUOI BAN -->

            <?php
            $bySeller = dbAll(
                "SELECT COALESCE(s.name, 'Hệ thống') AS name,
                        COUNT(DISTINCT o.id) AS orders,
                        SUM(oi.quantity) AS quantity,
                        SUM(oi.line_total) AS revenue
                 FROM order_items oi JOIN orders o ON o.id = oi.order_id
                 LEFT JOIN shops s ON s.seller_id = oi.seller_id
                 WHERE o.status = 'completed' AND o.payment_status = 'paid'
                 AND NOT " . refundedSql() . "
                 AND o.created_at >= ? AND o.created_at < ?
                 GROUP BY oi.seller_id, s.name ORDER BY revenue DESC",
                [$startDate, $endDate]
            );

            $byStatus = dbAll(
                "SELECT status, COUNT(*) AS total FROM orders
                 WHERE created_at >= ? AND created_at < ?
                 GROUP BY status",
                [$startDate, $endDate]
            );

            $counts = dbRow(
                "SELECT SUM(role = 'customer') AS customers,
                        SUM(role = 'seller') AS sellers,
                        (SELECT COUNT(*) FROM products) AS products,
                        (SELECT COALESCE(SUM(refund_amount), 0)
                         FROM support_requests WHERE status = 'refunded'
                         AND refunded_at >= ? AND refunded_at < ?) AS refunded
                 FROM users WHERE deleted_at IS NULL",
                [$startDate, $endDate]
            );
            ?>

            <section class="manage-panel">

                <h2>Theo người bán</h2>

                <div class="table-wrap">
                    <table class="manage-table">
                        <thead><tr><th>Cửa hàng</th><th>Đơn</th>
                            <th>Đã bán</th><th>Tiền hàng</th></tr></thead>
                        <tbody>
                        <?php foreach ($bySeller as $s): ?>
                            <tr><td><strong><?= e($s['name']) ?></strong></td>
                                <td><?= (int) $s['orders'] ?></td>
                                <td><?= (int) $s['quantity'] ?></td>
                                <td class="table-price"><?= money($s['revenue']) ?></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$bySeller): ?>
                            <tr><td colspan="4">Chưa có dữ liệu.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <p>
                    <?php foreach ($byStatus as $s): ?>
                        <span class="order-status status-<?= e($s['status']) ?>">
                            <?= e(orderStatusText($s['status'])) ?>:
                            <?= (int) $s['total'] ?></span>
                    <?php endforeach; ?>
                </p>

                <p class="analytics-tail">
                    <?= (int) $counts['customers'] ?> khách hàng,
                    <?= (int) $counts['sellers'] ?> người bán,
                    <?= (int) $counts['products'] ?> sản phẩm.
                    Đã hoàn tiền trong kỳ: <?= money($counts['refunded']) ?>.
                </p>

            </section>

            <!-- TOP SAN PHAM -->

            <section class="manage-panel">

                <h2>Top 10 sản phẩm bán chạy</h2>

                <p class="analytics-note">
                    Chỉ tính đơn đã hoàn thành và thanh toán.
                    Giá trị hàng bán chưa phân bổ voucher
                    hoặc phí vận chuyển.
                </p>

                <div class="table-wrap">

                    <table class="manage-table">

                        <thead>
                            <tr>
                                <th>Hạng</th>
                                <th>Sản phẩm</th>
                                <th>Số lượng bán</th>
                                <th>Giá trị hàng bán</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($topProducts as $i => $product): ?>

                                <tr>

                                    <td>
                                        <span class="rank-number">
                                            <?= $i + 1 ?>
                                        </span>
                                    </td>

                                    <td>

                                        <div class="table-product">

                                            <?php
                                            $image = productImage(
                                                $product['image']
                                            );
                                            ?>

                                            <?php if ($image): ?>

                                                <img src="<?= e($image) ?>"
                                                     alt="<?= e($product['product_name']) ?>">

                                            <?php endif; ?>

                                            <strong>
                                                <?= e($product['product_name']) ?>
                                            </strong>

                                        </div>

                                    </td>

                                    <td>
                                        <?= (int) $product['total_sold'] ?>
                                    </td>

                                    <td class="table-price">
                                        <?= money($product['sales_value']) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (!$topProducts): ?>

                                <tr>
                                    <td colspan="4">
                                        Chưa có dữ liệu bán hàng
                                        trong khoảng thời gian này.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <div class="detail-note">

                <i class="fa-solid fa-circle-info"></i>

                Số liệu Online Demo phục vụ kiểm thử,
                không phải tiền ngân hàng thực nhận.

            </div>

        </div>

    </div>

</main>

<?php
    require __DIR__ . '/../giao_dien_chung/footer.php';
    exit;
}

// ========================================================
// TRANG CHINH
// ========================================================

// Chi Admin moi duoc truy cap
$admin = requireRole('admin');

$pageTitle = 'Quản trị hệ thống';

// ========================================
// 1. THONG KE TAI KHOAN
// ========================================

// Tong so tai khoan
$totalUsers = $conn->query(
    "SELECT COUNT(*) FROM users"
)->fetch_row()[0];

// Tong so khach hang
$totalCustomers = $conn->query(
    "SELECT COUNT(*) FROM users
     WHERE role = 'customer'"
)->fetch_row()[0];

// Tong so nguoi ban
$totalSellers = $conn->query(
    "SELECT COUNT(*) FROM users
     WHERE role = 'seller'"
)->fetch_row()[0];

// Tong tai khoan bi khoa
$totalLocked = $conn->query(
    "SELECT COUNT(*) FROM users
     WHERE status = 0"
)->fetch_row()[0];

// Nguoi ban cho xet duyet
$totalSellerRequests = $conn->query(
    "SELECT COUNT(*) FROM seller_requests
     WHERE status = 'pending'"
)->fetch_row()[0];


// ========================================
// 2. THONG KE SAN PHAM
// ========================================

// Tong so san pham
$totalProducts = $conn->query(
    "SELECT COUNT(*) FROM products"
)->fetch_row()[0];

// Tong so danh muc
$totalCategories = $conn->query(
    "SELECT COUNT(*) FROM categories"
)->fetch_row()[0];

// San pham dang bat trang thai ban
$activeProducts = $conn->query(
    "SELECT COUNT(*) FROM products
     WHERE status = 1"
)->fetch_row()[0];

// San pham het hang
$outOfStock = $conn->query(
    "SELECT COUNT(*) FROM products
     WHERE stock = 0"
)->fetch_row()[0];


// ========================================
// 3. THONG KE DON HANG
// ========================================

// Tong so don hang
$totalOrders = $conn->query(
    "SELECT COUNT(*) FROM orders"
)->fetch_row()[0];

// Don hang cho xac nhan
$pendingOrders = $conn->query(
    "SELECT COUNT(*) FROM orders
     WHERE status = 'pending'"
)->fetch_row()[0];

// Don hang dang giao
$shippingOrders = $conn->query(
    "SELECT COUNT(*) FROM orders
     WHERE status = 'shipping'"
)->fetch_row()[0];

// Don hang hoan thanh
$completedOrders = $conn->query(
    "SELECT COUNT(*) FROM orders
     WHERE status = 'completed'"
)->fetch_row()[0];

// Don hang da huy
$cancelledOrders = $conn->query(
    "SELECT COUNT(*) FROM orders
     WHERE status = 'cancelled'"
)->fetch_row()[0];


// ========================================
// 4. THONG KE THANH TOAN
// ========================================

// Tong gia tri don COD hoan thanh
$revenue = $conn->query(
    "SELECT COALESCE(SUM(total), 0)
     FROM orders
     WHERE payment_method = 'cod'
     AND payment_status = 'paid'
     AND status = 'completed'"
)->fetch_row()[0];

// Tong giao dich Demo thanh cong
$totalPaidDemo = $conn->query(
    "SELECT COUNT(*) FROM payments
     WHERE status = 'paid'
     AND provider = 'demo'"
)->fetch_row()[0];

// Tong gia tri thanh toan Demo
$demoRevenue = $conn->query(
    "SELECT COALESCE(SUM(amount), 0)
     FROM payments
     WHERE status = 'paid'
     AND provider = 'demo'
     AND currency = 'VND'"
)->fetch_row()[0];

require __DIR__ . '/../giao_dien_chung/header.php';

?>

<main class="container">

    <section class="section">

        <span class="eyebrow">ADMIN DASHBOARD</span>

        <h1>
            Xin chào, <?= e($admin['fullname']) ?>
        </h1>

        <p>Trang tổng quan quản trị hệ thống.</p>


        <!-- ==============================
             MENU QUAN LY
        =============================== -->

        <?php
        $todo = [
            ['frontend/admin/nguoiban.php#seller-requests', 'người bán chờ duyệt',
                $totalSellerRequests],
            ['frontend/products/quanlysanpham.php?approval=pending', 'sản phẩm chờ duyệt', dbVal(
                "SELECT COUNT(*) FROM products WHERE approval = 'pending'")],
            ['frontend/admin/yeucau.php', 'yêu cầu hỗ trợ chờ xử lý', dbVal(
                "SELECT COUNT(*) FROM support_requests
                 WHERE status IN ('pending', 'approved')")],
            ['frontend/admin/danhgia.php?filter=reported', 'báo cáo đánh giá', dbVal(
                "SELECT COUNT(*) FROM review_reports WHERE status = 'open'")],
            ['frontend/admin/taikhoan.php', 'yêu cầu đặt lại mật khẩu', dbVal(
                "SELECT COUNT(*) FROM password_resets
                 WHERE status = 'requested'")]
        ];
        ?>

        <div class="todo-list">
            <?php foreach ($todo as [$path, $label, $count]): ?>
                <a class="<?= $count > 0 ? 'has-work' : '' ?>"
                   href="<?= url($path) ?>">
                    <strong><?= (int) $count ?></strong> <?= $label ?>
                </a>
            <?php endforeach; ?>
        </div>


        <!-- ==============================
             THONG KE TAI KHOAN
        =============================== -->

        <div class="section-heading">

            <h2>Thống kê tài khoản</h2>

        </div>

        <div class="dashboard-grid">

            <div class="dashboard-card">

                <i class="fa-solid fa-users"></i>

                <span>Tổng tài khoản</span>

                <h2><?= (int) $totalUsers ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-user"></i>

                <span>Khách hàng</span>

                <h2><?= (int) $totalCustomers ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-store"></i>

                <span>Người bán</span>

                <h2><?= (int) $totalSellers ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-user-lock"></i>

                <span>Tài khoản bị khóa</span>

                <h2><?= (int) $totalLocked ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-regular fa-clock"></i>

                <span>Người bán chờ duyệt</span>

                <h2><?= (int) $totalSellerRequests ?></h2>

            </div>

        </div>


        <!-- ==============================
             THONG KE SAN PHAM
        =============================== -->

        <div class="section-heading">

            <h2>Thống kê sản phẩm</h2>

        </div>

        <div class="dashboard-grid">

            <div class="dashboard-card">

                <i class="fa-solid fa-box"></i>

                <span>Tổng sản phẩm</span>

                <h2><?= (int) $totalProducts ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-layer-group"></i>

                <span>Danh mục</span>

                <h2><?= (int) $totalCategories ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-circle-check"></i>

                <span>Sản phẩm bật bán</span>

                <h2><?= (int) $activeProducts ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-box-open"></i>

                <span>Sản phẩm hết hàng</span>

                <h2><?= (int) $outOfStock ?></h2>

            </div>

        </div>


        <!-- ==============================
             THONG KE DON HANG
        =============================== -->

        <div class="section-heading">

            <h2>Thống kê đơn hàng</h2>

        </div>

        <div class="dashboard-grid">

            <div class="dashboard-card">

                <i class="fa-solid fa-bag-shopping"></i>

                <span>Tổng đơn hàng</span>

                <h2><?= (int) $totalOrders ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-regular fa-clock"></i>

                <span>Đơn chờ xác nhận</span>

                <h2><?= (int) $pendingOrders ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-truck"></i>

                <span>Đang giao hàng</span>

                <h2><?= (int) $shippingOrders ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-circle-check"></i>

                <span>Đơn hoàn thành</span>

                <h2><?= (int) $completedOrders ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-circle-xmark"></i>

                <span>Đơn đã hủy</span>

                <h2><?= (int) $cancelledOrders ?></h2>

            </div>

        </div>


        <!-- ==============================
             THONG KE THANH TOAN
        =============================== -->

        <div class="section-heading">

            <h2>Thống kê thanh toán</h2>

        </div>

        <div class="dashboard-grid">

            <div class="dashboard-card">

                <i class="fa-solid fa-money-bill-wave"></i>

                <span>Giá trị đơn COD hoàn thành</span>

                <h2><?= money($revenue) ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-circle-check"></i>

                <span>Giao dịch Demo thành công</span>

                <h2><?= (int) $totalPaidDemo ?></h2>

            </div>

            <div class="dashboard-card">

                <i class="fa-solid fa-wallet"></i>

                <span>Giá trị thanh toán Demo</span>

                <h2><?= money($demoRevenue) ?></h2>

            </div>

        </div>

        <div class="detail-note">

            <i class="fa-solid fa-circle-info"></i>

            Số liệu thanh toán Demo chỉ phục vụ
            kiểm thử hệ thống, không phải tiền
            ngân hàng thực nhận.

        </div>

    </section>

</main>

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>
