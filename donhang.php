<?php

require_once __DIR__ . '/functions.php';

$user = requireLogin();

if (!in_array($user['role'], ['admin', 'customer'], true)) {

    http_response_code(403);
    exit('Bạn không có quyền truy cập.');
}

$isAdmin = $user['role'] === 'admin' ? 1 : 0;

$userId = (int) $user['id'];

expireDemoPayments();

$pageTitle = $isAdmin
    ? 'Quản lý đơn hàng'
    : 'Đơn hàng của tôi';

// ==============================
// 1. XU LY CAP NHAT DON HANG
// ==============================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $orderId = (int) postText('order_id');

    $action = postText('action');

    $inTransaction = false;

    try {

        $conn->begin_transaction();
        $inTransaction = true;

        // Kiem tra quyen va khoa don hang
        $stmt = $conn->prepare(
            "SELECT * FROM orders
             WHERE id = ?
             AND (? = 1 OR user_id = ?)
             FOR UPDATE"
        );

        $stmt->bind_param(
            'iii', $orderId, $isAdmin, $userId
        );

        $stmt->execute();

        $order = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$order) {
            throw new DomainException(
                'Không tìm thấy đơn hàng được phép quản lý.'
            );
        }

        // Kiem tra dieu kien xu ly don hang
        if ($order['payment_method'] === 'online') {

            if (!$isAdmin ||
                $order['payment_status'] !== 'paid' ||
                !in_array(
                    $action,
                    ['confirm', 'ship', 'complete'],
                    true
                )) {

                throw new DomainException(
                    'Đơn trực tuyến chưa thanh toán hoặc '
                    . 'không được phép thực hiện thao tác này.'
                );
            }
        }

        $status = $order['status'];
        $payment = $order['payment_status'];

        // --------------------------
        // HUY DON HANG
        // --------------------------

        if ($action === 'cancel') {

            $allowed = $status === 'pending'
                || ($isAdmin && $status === 'confirmed');

            if (!$allowed || $payment !== 'unpaid') {

                throw new DomainException(
                    'Đơn hàng không còn đủ điều kiện hủy.'
                );
            }

            // Lay san pham can hoan kho
            $stmt = $conn->prepare(
                "SELECT product_id, quantity
                 FROM order_items
                 WHERE order_id = ?
                 ORDER BY product_id ASC"
            );

            $stmt->bind_param('i', $orderId);
            $stmt->execute();

            $items = $stmt->get_result()
                          ->fetch_all(MYSQLI_ASSOC);

            $stmt->close();

            if (!$items) {
                throw new DomainException(
                    'Đơn hàng không có chi tiết sản phẩm.'
                );
            }

            $restore = $conn->prepare(
                "UPDATE products
                 SET stock = stock + ?
                 WHERE id = ?"
            );

            foreach ($items as $item) {

                $qty = (int) $item['quantity'];
                $productId = (int) $item['product_id'];

                $restore->bind_param(
                    'ii', $qty, $productId
                );

                $restore->execute();

                if ($restore->affected_rows !== 1) {

                    throw new DomainException(
                        'Không thể khôi phục tồn kho.'
                    );
                }
            }

            $restore->close();

            // Hoan lai luot voucher
            if ($order['voucher_id'] !== null) {

                $voucherId = (int) $order['voucher_id'];

                $stmt = $conn->prepare(
                    "UPDATE vouchers
                     SET used_count = used_count - 1
                     WHERE id = ? AND used_count > 0"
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

            $status = 'cancelled';

        } elseif (
            $isAdmin &&
            $action === 'confirm' &&
            $status === 'pending'
        ) {

            $status = 'confirmed';

        } elseif (
            $isAdmin &&
            $action === 'ship' &&
            $status === 'confirmed'
        ) {

            $status = 'shipping';

        } elseif (
            $isAdmin &&
            $action === 'complete' &&
            $status === 'shipping'
        ) {

            // Chi danh dau sau khi giao va thu tien
            if ($order['payment_method'] === 'cod' &&
                postText('received_money') !== '1') {

                throw new DomainException(
                    'Cần xác nhận đã giao hàng và thu đủ tiền COD.'
                );
            }

            $status = 'completed';
            $payment = 'paid';

        } else {

            throw new DomainException(
                'Không được phép chuyển trạng thái này.'
            );
        }

        // Cap nhat trang thai
        $stmt = $conn->prepare(
            "UPDATE orders
             SET status = ?, payment_status = ?
             WHERE id = ?"
        );

        $stmt->bind_param(
            'ssi', $status, $payment, $orderId
        );

        $stmt->execute();
        $stmt->close();

        $conn->commit();
        $inTransaction = false;

        shopMessage(
            'Cập nhật đơn hàng thành công.'
        );

    } catch (DomainException $ex) {

        if ($inTransaction) {
            $conn->rollback();
        }

        shopMessage($ex->getMessage(), true);

    } catch (Throwable $ex) {

        if ($inTransaction) {
            $conn->rollback();
        }

        error_log($ex->getMessage());

        shopMessage(
            'Không thể cập nhật đơn hàng.',
            true
        );
    }

    redirect('donhang.php?id=' . $orderId);
}

// ==============================
// 2. XEM CHI TIET DON HANG
// ==============================

$selectedOrder = null;
$orderItems = [];

$detailId = (int) ($_GET['id'] ?? 0);

if ($detailId > 0) {

    $stmt = $conn->prepare(
        "SELECT * FROM orders
         WHERE id = ?
         AND (? = 1 OR user_id = ?)"
    );

    $stmt->bind_param(
        'iii', $detailId, $isAdmin, $userId
    );

    $stmt->execute();

    $selectedOrder =
        $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$selectedOrder) {

        http_response_code(404);

        exit('Không tìm thấy đơn hàng.');
    }

    $stmt = $conn->prepare(
        "SELECT * FROM order_items
         WHERE order_id = ?
         ORDER BY id"
    );

    $stmt->bind_param('i', $detailId);
    $stmt->execute();

    $orderItems = $stmt->get_result()
                       ->fetch_all(MYSQLI_ASSOC);

    $stmt->close();
}

// ==============================
// 3. TIM KIEM VA PHAN TRANG
// ==============================

$filter = isset($_GET['status']) &&
          is_string($_GET['status'])
    ? $_GET['status'] : '';

$allowedStatuses = [
    'pending', 'confirmed', 'shipping',
    'completed', 'cancelled'
];

if (!in_array($filter, $allowedStatuses, true)) {
    $filter = '';
}

$search = isset($_GET['q']) && is_string($_GET['q'])
    ? trim($_GET['q']) : '';

$keyword = '%' . $search . '%';

$page = min(100000, max(1, (int) ($_GET['page'] ?? 1)));

$offset = ($page - 1) * 20;

$stmt = $conn->prepare(
    "SELECT * FROM orders
     WHERE (? = 1 OR user_id = ?)
     AND (? = '' OR status = ?)
     AND order_code LIKE ?
     ORDER BY id DESC
     LIMIT 21 OFFSET ?"
);

$stmt->bind_param(
    'iisssi',
    $isAdmin,
    $userId,
    $filter,
    $filter,
    $keyword,
    $offset
);

$stmt->execute();

$orders = $stmt->get_result()
               ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

$hasNext = count($orders) > 20;

if ($hasNext) {
    array_pop($orders);
}

$message = takeShopMessage();

require 'header.php';
?>

<main class="container shopping-page">

    <div class="breadcrumb">

        <a href="<?= url() ?>">Trang chủ</a>
        / <?= e($pageTitle) ?>

    </div>

    <div class="section-heading">

        <div>
            <span class="eyebrow">ORDER MANAGEMENT</span>
            <h2><?= e($pageTitle) ?></h2>
        </div>

        <a href="<?= url(
            $isAdmin
                ? 'admin/index.php'
                : 'index.php#products'
        ) ?>">
            <?= $isAdmin
                ? 'Về quản trị'
                : 'Tiếp tục mua sắm' ?> →
        </a>

    </div>

    <?php if ($message): ?>

        <div class="alert
            <?= $message['error']
                ? 'alert-error'
                : 'alert-success' ?>">

            <?= e($message['text']) ?>

        </div>

    <?php endif; ?>

    <!-- CHI TIET DON HANG -->

    <?php if ($selectedOrder): ?>

        <?php $o = $selectedOrder; ?>

        <div class="cart-layout order-detail-layout">

            <section class="checkout-panel">

                <div class="section-heading">

                    <div>
                        <span class="eyebrow">
                            ORDER DETAILS
                        </span>

                        <h2><?= e($o['order_code']) ?></h2>

                        <p><?= e($o['created_at']) ?></p>
                    </div>

                    <span class="order-status status-<?= e($o['status']) ?>">
                        <?= e(orderStatusText($o['status'])) ?>
                    </span>

                </div>

                <div class="shipping-address">

                    <h3>Thông tin nhận hàng</h3>

                    <p><strong><?= e($o['receiver_name']) ?></strong></p>

                    <p><?= e($o['receiver_phone']) ?></p>

                    <p><?= e($o['receiver_address']) ?></p>

                    <?php if ($o['note']): ?>
                        <p>Ghi chú: <?= e($o['note']) ?></p>
                    <?php endif; ?>

                </div>

                <h3>Sản phẩm đã đặt</h3>

                <?php foreach ($orderItems as $item): ?>

                    <div class="checkout-product">

                        <?php $image = productImage($item['image']); ?>

                        <?php if ($image): ?>

                            <img src="<?= e($image) ?>"
                                 alt="<?= e($item['product_name']) ?>">

                        <?php endif; ?>

                        <div>
                            <strong><?= e($item['product_name']) ?></strong>

                            <small>
                                <?= money($item['price']) ?>
                                × <?= (int) $item['quantity'] ?>
                            </small>
                        </div>

                        <span><?= money($item['line_total']) ?></span>

                    </div>

                <?php endforeach; ?>

            </section>

            <aside class="order-summary">

                <h2>Thông tin thanh toán</h2>

                <div class="summary-row">
                    <span>Phương thức</span>
                    <strong>
                        <?= $o['payment_method'] === 'cod'
                            ? 'COD' : 'Trực tuyến' ?>
                    </strong>
                </div>

                <div class="summary-row">
                    <span>Trạng thái</span>
                    <strong>
                        <?= e(paymentStatusText($o['payment_status'])) ?>
                    </strong>
                </div>

                <div class="summary-row">
                    <span>Tiền hàng</span>
                    <strong><?= money($o['subtotal']) ?></strong>
                </div>

                <div class="summary-row">
                    <span>Vận chuyển</span>
                    <strong><?= money($o['shipping_fee']) ?></strong>
                </div>

                <div class="summary-row">
                    <span>Giảm giá <?= e($o['voucher_code'] ?? '') ?></span>
                    <strong>−<?= money($o['discount_amount']) ?></strong>
                </div>

                <div class="summary-total">
                    <span>Tổng tiền</span>
                    <strong><?= money($o['total']) ?></strong>
                </div>

                <?php if ($o['payment_method'] === 'online'): ?>

                    <a class="btn btn-primary checkout-button"
                       href="<?= url(
                           'thanhtoan.php?id=' . $o['id']
                       ) ?>">

                        <i class="fa-solid fa-qrcode"></i>

                        <?= $o['payment_status'] === 'unpaid'
                            ? 'Tiếp tục thanh toán'
                            : 'Xem giao dịch' ?>

                    </a>

                <?php endif; ?>

                <?php if (
                    $o['payment_method'] === 'cod' ||
                    (
                        $isAdmin &&
                        $o['payment_method'] === 'online' &&
                        $o['payment_status'] === 'paid'
                    )
                ): ?>

                    <form method="POST" class="order-actions">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e(csrfToken()) ?>">

                        <input type="hidden"
                               name="order_id"
                               value="<?= (int) $o['id'] ?>">

                        <?php if ($isAdmin && $o['status'] === 'pending'): ?>

                            <button type="submit"
                                    name="action"
                                    value="confirm"
                                    class="btn btn-primary">
                                Xác nhận đơn hàng
                            </button>

                        <?php elseif ($isAdmin && $o['status'] === 'confirmed'): ?>

                            <button type="submit"
                                    name="action"
                                    value="ship"
                                    class="btn btn-primary">
                                Chuyển sang giao hàng
                            </button>

                        <?php elseif ($isAdmin && $o['status'] === 'shipping'): ?>

                            <?php if ($o['payment_method'] === 'cod'): ?>

                                <label class="confirm-money">

                                    <input type="checkbox"
                                           name="received_money"
                                           value="1"
                                           required>

                                    Đã giao hàng và thu đủ tiền COD.

                                </label>

                            <?php endif; ?>

                            <button type="submit"
                                    name="action"
                                    value="complete"
                                    class="btn btn-primary">
                                Hoàn thành đơn hàng
                            </button>

                        <?php endif; ?>

                        <?php if (
                            $o['payment_method'] === 'cod' &&
                            $o['payment_status'] === 'unpaid' &&
                            (
                                $o['status'] === 'pending' ||
                                ($isAdmin && $o['status'] === 'confirmed')
                            )
                        ): ?>

                            <button type="submit"
                                    name="action"
                                    value="cancel"
                                    class="btn btn-danger-outline"
                                    onclick="return confirm('Bạn có chắc chắn muốn hủy đơn hàng?')">
                                Hủy đơn hàng
                            </button>

                        <?php endif; ?>

                    </form>

                <?php endif; ?>

                <a class="continue-shopping"
                   href="<?= url('donhang.php') ?>">
                    ← Danh sách đơn hàng
                </a>

            </aside>

        </div>

    <?php endif; ?>

    <!-- DANH SACH DON HANG -->

    <section class="manage-panel">

        <h2>Lịch sử đơn hàng</h2>

        <form method="GET" class="order-filter">

            <input type="search"
                   name="q"
                   value="<?= e($search) ?>"
                   placeholder="Tìm mã đơn hàng...">

            <select name="status">

                <option value="">Tất cả trạng thái</option>

                <?php foreach ($allowedStatuses as $s): ?>

                    <option value="<?= e($s) ?>"
                        <?= $filter === $s ? 'selected' : '' ?>>

                        <?= e(orderStatusText($s)) ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit" class="btn btn-primary">
                Tìm kiếm
            </button>

        </form>

        <div class="table-wrap">

            <table class="manage-table">

                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Ngày đặt</th>
                        <?php if ($isAdmin): ?>
                            <th>Người nhận</th>
                        <?php endif; ?>
                        <th>Tổng tiền</th>
                        <th>Thanh toán</th>
                        <th>Trạng thái</th>
                        <th>Chi tiết</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($orders as $o): ?>

                    <tr>

                        <td>
                            <strong><?= e($o['order_code']) ?></strong>
                        </td>

                        <td><?= e($o['created_at']) ?></td>

                        <?php if ($isAdmin): ?>
                            <td><?= e($o['receiver_name']) ?></td>
                        <?php endif; ?>

                        <td class="table-price">
                            <?= money($o['total']) ?>
                        </td>

                        <td>
                            <?= e(paymentStatusText($o['payment_status'])) ?>
                        </td>

                        <td>

                            <span class="order-status status-<?= e($o['status']) ?>">

                                <?= e(orderStatusText($o['status'])) ?>

                            </span>

                        </td>

                        <td>

                            <a class="action-edit"
                               href="<?= url('donhang.php?id=' . $o['id']) ?>">
                                Xem đơn
                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$orders): ?>

                    <tr>
                        <td colspan="<?= $isAdmin ? 7 : 6 ?>">
                            Chưa có đơn hàng phù hợp.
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
                       'status' => $filter,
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
                       'status' => $filter,
                       'page' => $page + 1
                   ])) ?>">
                    Trang sau
                </a>

            <?php endif; ?>

        </div>

    </section>

</main>

<?php require 'footer.php'; ?>