
<?php

require_once __DIR__ . '/../functions.php';

$admin = requireRole('admin');

$pageTitle = 'Quản lý thanh toán';

// =================================
// 1. THONG KE GIAO DICH DEMO
// =================================

$stats = $conn->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'paid') AS paid_count,
        SUM(status = 'pending') AS pending_count,
        SUM(status IN (
            'failed', 'cancelled', 'expired'
        )) AS failed_count,
        COALESCE(SUM(
            CASE
                WHEN status = 'paid'
                THEN amount
                ELSE 0
            END
        ), 0) AS paid_amount
     FROM payments
     WHERE provider = 'demo'
       AND currency = 'VND'"
)->fetch_assoc();

// =================================
// 2. TIM KIEM VA LOC GIAO DICH
// =================================

$search = isset($_GET['q']) &&
          is_string($_GET['q'])
    ? trim($_GET['q'])
    : '';

$status = isset($_GET['status']) &&
          is_string($_GET['status'])
    ? $_GET['status']
    : '';

$allowed = [
    'pending',
    'paid',
    'failed',
    'cancelled',
    'expired'
];

if (!in_array($status, $allowed, true)) {
    $status = '';
}

$keyword = '%' . $search . '%';

$page = min(
    100000,
    max(1, (int) ($_GET['page'] ?? 1))
);

$offset = ($page - 1) * 20;

$stmt = $conn->prepare(
    "SELECT p.*,
            o.order_code,
            o.payment_status AS order_payment_status,
            o.status AS order_status
     FROM payments p
     JOIN orders o ON o.id = p.order_id
     WHERE p.provider = 'demo'
       AND (? = '' OR p.status = ?)
       AND o.order_code LIKE ?
     ORDER BY p.id DESC
     LIMIT 21 OFFSET ?"
);

$stmt->bind_param(
    'sssi',
    $status,
    $status,
    $keyword,
    $offset
);

$stmt->execute();

$payments = $stmt->get_result()
                 ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

$hasNext = count($payments) > 20;

if ($hasNext) {
    array_pop($payments);
}

// =================================
// 3. XEM CHI TIET GIAO DICH
// =================================

$selected = null;
$events = [];

$paymentId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if ($paymentId && $paymentId > 0) {

    $stmt = $conn->prepare(
        "SELECT p.*, o.order_code,
                o.total AS order_total,
                o.payment_status AS order_payment_status
         FROM payments p
         JOIN orders o ON o.id = p.order_id
         WHERE p.id = ?
           AND p.provider = 'demo'"
    );

    $stmt->bind_param('i', $paymentId);
    $stmt->execute();

    $selected = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$selected) {

        http_response_code(404);
        exit('Không tìm thấy giao dịch.');
    }

    // Lay nhat ky webhook
    $stmt = $conn->prepare(
        "SELECT id, event_key, event_type,
                amount, signature_valid,
                result, created_at
         FROM payment_events
         WHERE payment_id = ?
         ORDER BY id DESC
         LIMIT 100"
    );

    $stmt->bind_param('i', $paymentId);
    $stmt->execute();

    $events = $stmt->get_result()
                   ->fetch_all(MYSQLI_ASSOC);

    $stmt->close();
}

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

            <a class="active"
               href="<?= url('admin/thanhtoan.php') ?>">

                <i class="fa-solid fa-wallet"></i>
                Thanh toán

            </a>

        </aside>

        <div class="manage-content">

            <div class="manage-heading">

                <div>

                    <span class="eyebrow">
                        PAYMENT MANAGEMENT
                    </span>

                    <h1>Quản lý giao dịch thanh toán</h1>

                    <p>
                        Theo dõi giao dịch và nhật ký webhook.
                    </p>

                </div>

            </div>

            <div class="detail-note">

                <i class="fa-solid fa-circle-info"></i>

                Dữ liệu dưới đây thuộc môi trường
                thanh toán Demo, không phải tiền thực nhận.

            </div>

            <!-- THE THONG KE -->

            <div class="manage-stats payment-admin-stats">

                <div>

                    <i class="fa-solid fa-wallet"></i>

                    <span>Giá trị đã thanh toán Demo</span>

                    <strong class="stat-money">

                        <?= money($stats['paid_amount']) ?>

                    </strong>

                </div>

                <div>

                    <i class="fa-solid fa-circle-check"></i>

                    <span>Thành công</span>

                    <strong>
                        <?= (int) $stats['paid_count'] ?>
                    </strong>

                </div>

                <div>

                    <i class="fa-regular fa-clock"></i>

                    <span>Đang chờ</span>

                    <strong>
                        <?= (int) $stats['pending_count'] ?>
                    </strong>

                </div>

                <div>

                    <i class="fa-solid fa-circle-xmark"></i>

                    <span>Không thành công</span>

                    <strong>
                        <?= (int) $stats['failed_count'] ?>
                    </strong>

                </div>

            </div>

            <!-- CHI TIET GIAO DICH -->

            <?php if ($selected): ?>

                <section class="manage-panel"
                         id="payment-detail">

                    <h2>Chi tiết giao dịch</h2>

                    <div class="manage-form-grid">

                        <div class="payment-detail-row">

                            <small>Mã đơn hàng</small>

                            <strong>
                                <?= e($selected['order_code']) ?>
                            </strong>

                        </div>

                        <div class="payment-detail-row">

                            <small>Mã yêu cầu thanh toán</small>

                            <strong>
                                <?= e($selected['gateway_order_code']) ?>
                            </strong>

                        </div>

                        <div class="payment-detail-row">

                            <small>Số tiền giao dịch</small>

                            <strong>
                                <?= money($selected['amount']) ?>
                            </strong>

                        </div>

                        <div class="payment-detail-row">

                            <small>Tổng tiền đơn hàng</small>

                            <strong>
                                <?= money($selected['order_total']) ?>
                            </strong>

                        </div>

                        <div class="payment-detail-row">

                            <small>Trạng thái giao dịch</small>

                            <strong>
                                <?= e(demoPaymentStatus(
                                    $selected['status']
                                )) ?>
                            </strong>

                        </div>

                        <div class="payment-detail-row">

                            <small>Thanh toán của đơn hàng</small>

                            <strong>
                                <?= e(paymentStatusText(
                                    $selected['order_payment_status']
                                )) ?>
                            </strong>

                        </div>

                        <div class="payment-detail-row">

                            <small>Mã giao dịch</small>

                            <strong>
                                <?= e(
                                    $selected['transaction_ref']
                                    ?? 'Chưa có'
                                ) ?>
                            </strong>

                        </div>

                        <div class="payment-detail-row">

                            <small>Thời điểm thanh toán</small>

                            <strong>
                                <?= e(
                                    $selected['paid_at']
                                    ?? 'Chưa thanh toán'
                                ) ?>
                            </strong>

                        </div>

                    </div>

                    <div class="dashboard-links">

                        <a class="btn btn-primary"
                           href="<?= url(
                               'donhang.php?id='
                               . $selected['order_id']
                           ) ?>">

                            Xem đơn hàng

                        </a>

                        <a class="btn btn-outline"
                           href="<?= url(
                               'admin/thanhtoan.php'
                           ) ?>">

                            Đóng chi tiết

                        </a>

                    </div>

                    <!-- NHAT KY WEBHOOK -->

                    <h2>Nhật ký webhook</h2>

                    <div class="table-wrap">

                        <table class="manage-table">

                            <thead>
                                <tr>
                                    <th>Sự kiện</th>
                                    <th>Số tiền</th>
                                    <th>Chữ ký</th>
                                    <th>Kết quả</th>
                                    <th>Thời gian</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php foreach ($events as $ev): ?>

                                <tr>

                                    <td>

                                        <?= e($ev['event_type']) ?>

                                        <br>

                                        <small>
                                            <?= e($ev['event_key']) ?>
                                        </small>

                                    </td>

                                    <td>
                                        <?= money($ev['amount']) ?>
                                    </td>

                                    <td>
                                        <?= $ev['signature_valid']
                                            ? 'Hợp lệ'
                                            : 'Không hợp lệ' ?>
                                    </td>

                                    <td>

                                        <span class="status-tag
                                            <?= $ev['result'] === 'applied'
                                                ? 'status-active'
                                                : 'status-hidden' ?>">

                                            <?= e($ev['result']) ?>

                                        </span>

                                    </td>

                                    <td>
                                        <?= e($ev['created_at']) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (!$events): ?>

                                <tr>
                                    <td colspan="5">
                                        Chưa có sự kiện webhook.
                                    </td>
                                </tr>

                            <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </section>

            <?php endif; ?>

            <!-- DANH SACH GIAO DICH -->

            <section class="manage-panel">

                <h2>Danh sách giao dịch</h2>

                <form method="GET" class="order-filter">

                    <input type="search"
                           name="q"
                           value="<?= e($search) ?>"
                           placeholder="Nhập mã đơn hàng...">

                    <select name="status">

                        <option value="">
                            Tất cả trạng thái
                        </option>

                        <?php foreach ($allowed as $s): ?>

                            <option value="<?= e($s) ?>"
                                <?= $status === $s
                                    ? 'selected' : '' ?>>

                                <?= e(demoPaymentStatus($s)) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <button class="btn btn-primary">
                        Tìm kiếm
                    </button>

                </form>

                <div class="table-wrap">

                    <table class="manage-table">

                        <thead>

                            <tr>
                                <th>ID</th>
                                <th>Mã đơn</th>
                                <th>Cổng thanh toán</th>
                                <th>Số tiền</th>
                                <th>Trạng thái</th>
                                <th>Ngày tạo</th>
                                <th>Chi tiết</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php foreach ($payments as $p): ?>

                            <tr>

                                <td><?= (int) $p['id'] ?></td>

                                <td>
                                    <strong>
                                        <?= e($p['order_code']) ?>
                                    </strong>
                                </td>

                                <td><?= e($p['provider']) ?></td>

                                <td class="table-price">

                                    <?= money($p['amount']) ?>

                                </td>

                                <td>

                                    <span class="payment-state
                                        payment-state-<?= e($p['status']) ?>">

                                        <?= e(demoPaymentStatus(
                                            $p['status']
                                        )) ?>

                                    </span>

                                </td>

                                <td><?= e($p['created_at']) ?></td>

                                <td>

                                    <a class="action-edit"
                                       href="<?= url(
                                           'admin/thanhtoan.php?id='
                                           . $p['id']
                                           . '#payment-detail'
                                       ) ?>">

                                        Xem chi tiết

                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$payments): ?>

                            <tr>
                                <td colspan="7">
                                    Không có giao dịch phù hợp.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <div class="pagination">

                    <?php if ($page > 1): ?>

                        <a class="btn btn-outline"
                           href="?<?= e(http_build_query([
                               'q' => $search,
                               'status' => $status,
                               'page' => $page - 1
                           ])) ?>">

                            Trang trước

                        </a>

                    <?php endif; ?>

                    <span>Trang <?= $page ?></span>

                    <?php if ($hasNext): ?>

                        <a class="btn btn-outline"
                           href="?<?= e(http_build_query([
                               'q' => $search,
                               'status' => $status,
                               'page' => $page + 1
                           ])) ?>">

                            Trang sau

                        </a>

                    <?php endif; ?>

                </div>

            </section>

        </div>

    </div>

</main>

<?php require __DIR__ . '/../footer.php'; ?>
