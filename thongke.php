
<?php

require_once __DIR__ . '/../functions.php';

$admin = requireRole('admin');

$pageTitle = 'Thống kê bán hàng';

// ========================================
// 1. CHON KHOANG THOI GIAN
// ========================================

$period = $_GET['period'] ?? 'day';

if (!in_array($period, ['day', 'month', 'year'], true)) {
    $period = 'day';
}

$today = new DateTimeImmutable('today');

switch ($period) {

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

for ($date = $start; $date < $end; $date = $date->modify($step)) {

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

require __DIR__ . '/../header.php';

?>

<main class="container manage-container">

    <div class="manage-layout">

        <!-- SIDEBAR -->

        <aside class="manage-sidebar">

            <div class="manage-brand">
                <i class="fa-solid fa-shield-halved"></i>

                <div>
                    <strong>Admin Center</strong>
                    <small>Quản trị hệ thống</small>
                </div>
            </div>

            <a href="<?= url('admin/index.php') ?>">
                <i class="fa-solid fa-gauge-high"></i>
                Tổng quan
            </a>

            <a href="<?= url('quanlysanpham.php') ?>">
                <i class="fa-solid fa-box"></i>
                Sản phẩm
            </a>

            <a href="<?= url('admin/danhmuc.php') ?>">
                <i class="fa-solid fa-layer-group"></i>
                Danh mục
            </a>

            <a href="<?= url('donhang.php') ?>">
                <i class="fa-solid fa-bag-shopping"></i>
                Đơn hàng
            </a>

            <a href="<?= url('admin/taikhoan.php') ?>">
                <i class="fa-solid fa-users"></i>
                Tài khoản
            </a>

            <a href="<?= url('admin/voucher.php') ?>">
                <i class="fa-solid fa-ticket"></i>
                Voucher
            </a>

            <a href="<?= url('admin/thanhtoan.php') ?>">
                <i class="fa-solid fa-wallet"></i>
                Thanh toán
            </a>

            <a class="active"
               href="<?= url('admin/thongke.php') ?>">

                <i class="fa-solid fa-chart-column"></i>
                Thống kê

            </a>

        </aside>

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

                    </select>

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

<?php require __DIR__ . '/../footer.php'; ?>
