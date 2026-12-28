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
    <div><i class="fa-solid fa-sack-dollar"></i><span>Tiền hàng đã bán</span><strong><?= money($total['revenue']) ?></strong></div>
    <div><i class="fa-solid fa-receipt"></i><span>Đơn hoàn thành</span><strong><?= (int) $total['orders'] ?></strong></div>
    <div><i class="fa-solid fa-box-open"></i><span>Sản phẩm đã bán</span><strong><?= (int) $total['quantity'] ?></strong></div>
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
    <div class="status-counts">
    <?php foreach (['pending', 'confirmed', 'shipping', 'completed', 'cancelled'] as $s): ?>
        <p><span class="order-status status-<?= $s ?>"><?= e(orderStatusText($s)) ?></span>
            <strong><?= (int) ($statuses[$s] ?? 0) ?></strong></p>
    <?php endforeach; ?>
    </div>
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

$shop = shopOf($sellerId);

// ========================================
// 2. VIEC CAN LAM: [duong dan, ten, so luong]
// ========================================

$todo = [
    ['frontend/seller/donhang.php?status=pending', 'Chờ xác nhận', dbVal(
        "SELECT COUNT(*) FROM order_fulfilments f
         JOIN orders o ON o.id = f.order_id
         WHERE f.seller_id = ? AND f.status = 'pending'
         AND (o.payment_method = 'cod' OR o.payment_status = 'paid')",
        [$sellerId])],
    ['frontend/seller/donhang.php?status=confirmed', 'Chờ bàn giao', dbVal(
        "SELECT COUNT(*) FROM order_fulfilments
         WHERE seller_id = ? AND status = 'confirmed'", [$sellerId])],
    ['frontend/products/quanlysanpham.php?trang=tonkho&filter=low', 'Sắp hết hàng', dbVal(
        "SELECT COUNT(*) FROM products
         WHERE seller_id = ? AND stock BETWEEN 1 AND 5", [$sellerId])],
    ['frontend/products/quanlysanpham.php?approval=pending', 'Sản phẩm chờ duyệt', dbVal(
        "SELECT COUNT(*) FROM products
         WHERE seller_id = ? AND approval = 'pending'", [$sellerId])],
    ['frontend/seller/danhgia.php', 'Đánh giá chưa phản hồi', dbVal(
        "SELECT COUNT(*) FROM reviews r
         JOIN products p ON p.id = r.product_id
         WHERE p.seller_id = ? AND r.reply IS NULL
         AND r.status = 'visible'", [$sellerId])]
];

// ========================================
// 3. SO LIEU 30 NGAY, SO VOI 30 NGAY TRUOC DO
// Chi tinh hang cua Seller nay, don hoan thanh,
// da thanh toan va chua hoan tien
// ========================================

$soldSql = "FROM order_items oi JOIN orders o ON o.id = oi.order_id
    WHERE oi.seller_id = ? AND o.status = 'completed'
    AND o.payment_status = 'paid' AND NOT " . refundedSql();

function sellerFigures($soldSql, $sellerId, $from, $to)
{
    $row = dbRow(
        "SELECT COALESCE(SUM(oi.line_total), 0) AS revenue,
                COALESCE(SUM(oi.quantity), 0) AS quantity,
                COUNT(DISTINCT o.id) AS orders $soldSql
         AND o.created_at >= ? AND o.created_at < ?",
        [$sellerId, $from, $to]
    );

    $row['average'] = $row['orders'] ? round($row['revenue'] / $row['orders']) : 0;
    $row['new'] = dbVal(
        "SELECT COUNT(*) FROM order_fulfilments f JOIN orders o ON o.id = f.order_id
         WHERE f.seller_id = ? AND o.created_at >= ? AND o.created_at < ?",
        [$sellerId, $from, $to]
    );

    return $row;
}

$now = sellerFigures($soldSql, $sellerId,
    date('Y-m-d', strtotime('-29 days')), date('Y-m-d', strtotime('+1 day')));
$before = sellerFigures($soldSql, $sellerId,
    date('Y-m-d', strtotime('-59 days')), date('Y-m-d', strtotime('-29 days')));

// [ten, bieu tuong, khoa, la tien]
$cards = [
    ['Doanh thu', 'fa-sack-dollar', 'revenue', true],
    ['Đơn hàng mới', 'fa-receipt', 'new', false],
    ['Sản phẩm đã bán', 'fa-box-open', 'quantity', false],
    ['Trung bình mỗi đơn', 'fa-scale-balanced', 'average', true]
];

// ========================================
// 4. BIEU DO DOANH THU: 7 ngay, 30 ngay hoac 12 thang
// ========================================

$ranges = ['7' => '7 ngày qua', '30' => '30 ngày qua', 'thang' => '12 tháng qua'];
$range = isset($ranges[getStr('xem')]) ? getStr('xem') : '30';

$byMonth = $range === 'thang';
$count = $byMonth ? 12 : (int) $range;
$times = [];

for ($i = $count - 1; $i >= 0; $i--) {
    $times[] = $byMonth
        ? strtotime(date('Y-m-01') . " -$i months")
        : strtotime("-$i days");
}

$found = array_column(dbAll(
    "SELECT DATE_FORMAT(o.created_at, '" . ($byMonth ? '%Y-%m' : '%Y-%m-%d') . "') AS d,
            SUM(oi.line_total) AS v $soldSql AND o.created_at >= ? GROUP BY d",
    [$sellerId, date('Y-m-d', $times[0])]
), 'v', 'd');

// Moi diem: [nhan ngan, nhan day du, so tien]
$points = [];

foreach ($times as $n => $time) {
    $points[] = [
        $byMonth ? 'T' . date('n', $time)
            : ($count === 7 || ($count - 1 - $n) % 5 === 0 ? date('d/m', $time) : ''),
        $byMonth ? 'Tháng ' . date('n/Y', $time) : date('d/m/Y', $time),
        (int) ($found[date($byMonth ? 'Y-m' : 'Y-m-d', $time)] ?? 0)
    ];
}

// Muc tren cung cua truc dung: so tron gan nhat, chia deu 4 vach
$highest = max(1000, ...array_column($points, 2));
$unit = pow(10, floor(log10($highest)));
$top = $unit * 10;

foreach ([1, 2, 4, 6, 8] as $n) {
    if ($unit * $n >= $highest) {
        $top = $unit * $n;
        break;
    }
}

// Duong cong di qua tung diem, khong vot qua diem cao nhat hay thap nhat
$line = '';

foreach ($points as $n => $point) {

    $x = round(($n + 0.5) / $count * 100, 3);
    $y = round(100 - $point[2] / $top * 100, 3);

    if ($n === 0) {
        $line = "M$x $y";
        $firstX = $x;
    } else {
        $middle = round(($lastX + $x) / 2, 3);
        $line .= " C$middle $lastY $middle $y $x $y";
    }

    $lastX = $x;
    $lastY = $y;
}

// 1.500.000 -> 1,5 tr
function shortMoney($value)
{
    if ($value >= 1000000) {
        return str_replace('.', ',', (string) round($value / 1000000, 2)) . ' tr';
    }

    return $value >= 1000 ? round($value / 1000) . 'k' : (string) (int) $value;
}

// ========================================
// 5. SAN PHAM VA DON HANG CUA SHOP
// ========================================

$bestProducts = dbAll(
    "SELECT p.id, p.name, p.image, p.stock, x.sold
     FROM (SELECT oi.product_id, SUM(oi.quantity) AS sold $soldSql
           GROUP BY oi.product_id) x
     JOIN products p ON p.id = x.product_id AND p.seller_id = ?
     ORDER BY x.sold DESC, p.id LIMIT 5",
    [$sellerId, $sellerId]
);

$products = dbAll(
    "SELECT p.id, p.name, p.sku, p.image, p.price, p.stock, p.status, p.approval,
            COALESCE(x.sold, 0) AS sold
     FROM products p
     LEFT JOIN (SELECT oi.product_id, SUM(oi.quantity) AS sold $soldSql
                GROUP BY oi.product_id) x ON x.product_id = p.id
     WHERE p.seller_id = ? ORDER BY p.id DESC LIMIT 6",
    [$sellerId, $sellerId]
);

$newOrders = dbAll(
    "SELECT o.id, o.order_code, o.created_at, f.status, f.received_at,
            SUM(oi.line_total) AS amount
     FROM order_fulfilments f
     JOIN orders o ON o.id = f.order_id
     JOIN order_items oi ON oi.order_id = o.id AND oi.seller_id = f.seller_id
     WHERE f.seller_id = ?
     GROUP BY o.id, o.order_code, o.created_at, f.status, f.received_at
     ORDER BY o.id DESC LIMIT 5",
    [$sellerId]
);

// Tinh trang hang: [lop mau, chu]
function stockState($product)
{
    if (($product['approval'] ?? 'approved') === 'pending') {
        return ['is-low', 'Chờ duyệt'];
    }

    if (($product['approval'] ?? 'approved') === 'rejected') {
        return ['is-out', 'Bị từ chối'];
    }

    if (isset($product['status']) && !(int) $product['status']) {
        return ['is-off', 'Đang ẩn'];
    }

    if ((int) $product['stock'] === 0) {
        return ['is-out', 'Hết hàng'];
    }

    return (int) $product['stock'] <= 5
        ? ['is-low', 'Sắp hết'] : ['is-in', 'Còn hàng'];
}

// Anh nho cua san pham
function smallPhoto($file)
{
    $image = productImage($file);

    return $image
        ? '<img src="' . e($image) . '" alt="">'
        : '<span class="no-photo"><i class="fa-regular fa-image"></i></span>';
}

// ========================================
// 6. HIEN THI GIAO DIEN
// ========================================

require __DIR__ . '/../giao_dien_chung/header.php';

$orderItems = orderProducts(array_column($newOrders, 'id'), $sellerId);

?>

<main class="container manage-container">

    <div class="manage-heading">
        <div>
            <h1>Xin chào, <?= e($seller['fullname']) ?></h1>
            <p>Tình hình cửa hàng trong 30 ngày gần nhất.</p>
        </div>
        <a class="btn btn-outline" href="<?= e(url('frontend/products/cuahang.php?id=' . $sellerId)) ?>">
            <i class="fa-solid fa-store"></i> Xem cửa hàng
        </a>
    </div>

    <?php if ($shop['status'] !== 'active'): ?>
        <div class="alert alert-error">
            Cửa hàng đang bị tạm đình chỉ:
            <?= e($shop['violation_note']) ?>
        </div>
    <?php endif; ?>

    <!-- ========================================
         A. BON SO LIEU CHINH
    ======================================== -->

    <section class="kpi-grid seller-kpi" aria-label="Số liệu chính">

        <?php foreach ($cards as [$label, $icon, $key, $isMoney]): ?>

            <?php $change = $before[$key] > 0
                ? round(($now[$key] - $before[$key]) / $before[$key] * 100) : null; ?>

            <div class="kpi">
                <i class="fa-solid <?= $icon ?>"></i>
                <span><?= $label ?></span>
                <strong><?= $isMoney ? money($now[$key]) : number_format($now[$key], 0, ',', '.') ?></strong>
                <small>
                    <?php if ($change === null): ?>
                        Chưa có số liệu kỳ trước
                    <?php else: ?>
                        <b><i class="fa-solid fa-arrow-<?= $change < 0 ? 'down' : 'up' ?>"></i>
                            <?= abs($change) ?>%</b>
                        so với 30 ngày trước
                    <?php endif; ?>
                </small>
            </div>

        <?php endforeach; ?>

    </section>

    <!-- ========================================
         B. VIEC CAN LAM
    ======================================== -->

    <section class="board need-work" aria-label="Việc cần làm">
        <h2><i class="fa-solid fa-bolt"></i> Việc cần làm</h2>
        <div>
            <?php foreach ($todo as [$path, $label, $number]): ?>
                <a class="<?= $number > 0 ? 'has-work' : '' ?>" href="<?= e(url($path)) ?>">
                    <span><?= $label ?></span>
                    <strong><?= (int) $number ?></strong>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <div class="dash-grid">

        <!-- ========================================
             C. DOANH THU THEO THOI GIAN
        ======================================== -->

        <section class="board">

            <div class="board-head">
                <h2>Doanh thu theo thời gian</h2>
                <form method="GET" class="mini-select">
                    <select name="xem" aria-label="Khoảng thời gian" onchange="this.form.submit()">
                        <?php foreach ($ranges as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $range === (string) $key ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <div class="day-chart line-chart" id="dayChart">

                <div class="day-axis" aria-hidden="true">
                    <?php foreach ([4, 3, 2, 1, 0] as $n): ?>
                        <span><?= shortMoney($top * $n / 4) ?></span>
                    <?php endforeach; ?>
                </div>

                <div class="day-columns<?= $count < 30 ? ' is-month' : '' ?>">

                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                        <path class="line-area" d="<?= $line ?> L<?= $lastX ?> 100 L<?= $firstX ?> 100 Z"/>
                        <path class="line-path" d="<?= $line ?>"/>
                    </svg>

                    <?php foreach ($points as [$short, $full, $value]): ?>
                        <div class="day" tabindex="0"
                             aria-label="<?= $full ?>: <?= e(money($value)) ?>"
                             data-date="<?= $full ?>" data-total="<?= e(money($value)) ?>">
                            <div><i class="<?= $value || $count < 30 ? 'is-dot' : '' ?>"
                                    style="bottom: <?= round($value / $top * 100, 2) ?>%"></i></div>
                            <small><?= $short ?></small>
                        </div>
                    <?php endforeach; ?>

                </div>

                <div class="day-tip" hidden></div>

            </div>

            <p class="board-note">
                Đơn hoàn thành, đã thanh toán, chưa hoàn tiền. Chưa trừ voucher và phí;
                gồm cả giao dịch mô phỏng, không phải tiền thực nhận.
            </p>

        </section>

        <!-- ========================================
             D. SAN PHAM BAN CHAY
        ======================================== -->

        <section class="board">

            <div class="board-head">
                <h2>Sản phẩm bán chạy</h2>
                <a href="<?= e(url('frontend/seller/index.php?trang=thongke')) ?>">
                    Xem doanh thu <i class="fa-solid fa-chevron-right"></i></a>
            </div>

            <?php foreach ($bestProducts as $p): ?>
                <?php [$class, $text] = stockState($p); ?>
                <a class="best-item" href="<?= e(url('frontend/products/quanlysanpham.php?edit=' . $p['id'] . '#product-form')) ?>">
                    <?= smallPhoto($p['image']) ?>
                    <span><strong><?= e($p['name']) ?></strong>
                        <small>Đã bán <?= (int) $p['sold'] ?></small></span>
                    <span><small>Còn <?= (int) $p['stock'] ?></small>
                        <b class="stock-state <?= $class ?>"><?= $text ?></b></span>
                </a>
            <?php endforeach; ?>

            <?php if (!$bestProducts): ?>
                <p class="board-note">Chưa có sản phẩm nào được bán. Đơn hoàn thành đầu tiên sẽ hiện ở đây.</p>
            <?php endif; ?>

        </section>

        <!-- ========================================
             E. DANH SACH SAN PHAM
        ======================================== -->

        <section class="board dash-wide">

            <div class="board-head">
                <h2>Danh sách sản phẩm</h2>
                <div class="head-actions">
                    <a href="<?= e(url('frontend/products/quanlysanpham.php')) ?>">Xem tất cả</a>
                    <a class="btn btn-primary" href="<?= e(url('frontend/products/quanlysanpham.php#product-form')) ?>">
                        <i class="fa-solid fa-plus"></i> Thêm sản phẩm</a>
                </div>
            </div>

            <div class="table-wrap">
                <table class="manage-table seller-products">
                    <thead><tr><th>Sản phẩm</th><th>Giá bán</th><th>Tồn kho</th>
                        <th>Tình trạng</th><th>Đã bán</th><th>Thao tác</th></tr></thead>
                    <tbody>
                    <?php foreach ($products as $p): ?>
                        <?php [$class, $text] = stockState($p); ?>
                        <tr>
                            <td><div class="table-product">
                                <?= smallPhoto($p['image']) ?>
                                <div><strong><?= e($p['name']) ?></strong><small><?= e($p['sku']) ?></small></div>
                            </div></td>
                            <td class="table-price"><?= money($p['price']) ?></td>
                            <td><?= (int) $p['stock'] ?></td>
                            <td><b class="stock-state <?= $class ?>"><?= $text ?></b></td>
                            <td><?= (int) $p['sold'] ?></td>
                            <td><a class="action-icon is-edit" title="Sửa" aria-label="Sửa"
                                   href="<?= e(url('frontend/products/quanlysanpham.php?edit=' . $p['id'] . '#product-form')) ?>"><i
                                   class="fa-solid fa-pen"></i></a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$products): ?>
                        <tr><td colspan="6">Cửa hàng chưa có sản phẩm. Bấm "Thêm sản phẩm" để đăng bán.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </section>

        <!-- ========================================
             F. DON MOI NHAT
        ======================================== -->

        <section class="board dash-wide">

            <div class="board-head">
                <h2>Đơn hàng mới nhất</h2>
                <a href="<?= e(url('frontend/seller/donhang.php')) ?>">
                    Xem tất cả <i class="fa-solid fa-chevron-right"></i></a>
            </div>

            <div class="table-wrap">
                <table class="manage-table dash-table">
                    <thead><tr><th>Đơn hàng</th><th>Ngày đặt</th><th>Tiền hàng của bạn</th>
                        <th>Trạng thái</th><th>Chi tiết</th></tr></thead>
                    <tbody>
                    <?php foreach ($newOrders as $o): ?>
                        <tr>
                            <td><?php printOrderProduct($orderItems[$o['id']] ?? [], $o['order_code']); ?></td>
                            <td><?= date('d/m/Y H:i', strtotime($o['created_at'])) ?></td>
                            <td class="table-price"><?= money($o['amount']) ?></td>
                            <td><span class="order-status status-<?= e($o['status']) ?>"><?= e(fulfilmentText($o)) ?></span></td>
                            <td><a class="action-edit" href="<?= e(url('frontend/seller/donhang.php?id=' . $o['id'])) ?>">Xem đơn</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$newOrders): ?>
                        <tr><td colspan="5">Chưa có đơn hàng nào.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </section>

    </div>

</main>

<script>
// Bieu do: ro chuot hoac chon tung diem de xem so tien
(function () {

    const chart = document.getElementById('dayChart');
    const tip = chart.querySelector('.day-tip');

    function show(day) {

        const title = document.createElement('small');
        const value = document.createElement('strong');

        title.textContent = day.dataset.date;
        value.textContent = day.dataset.total;
        tip.replaceChildren(title, value);
        tip.hidden = false;

        const box = chart.getBoundingClientRect();
        const at = day.getBoundingClientRect();
        const left = at.left - box.left + at.width / 2 - tip.offsetWidth / 2;

        tip.style.left = Math.max(0,
            Math.min(left, box.width - tip.offsetWidth)) + 'px';
    }

    chart.querySelectorAll('.day').forEach(function (day) {
        ['mouseenter', 'focus', 'click'].forEach(function (name) {
            day.addEventListener(name, function () { show(day); });
        });
    });

    ['mouseleave', 'focusout'].forEach(function (name) {
        chart.addEventListener(name, function () { tip.hidden = true; });
    });

})();
</script>

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>