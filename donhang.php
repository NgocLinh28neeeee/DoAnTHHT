<?php

require_once __DIR__ . '/../functions.php';

// ========================================
// 1. KIEM TRA QUYEN NGUOI BAN
// ========================================

$seller = requireRole('seller');

$sellerId = (int) $seller['id'];

$pageTitle = 'Đơn hàng của người bán';

// ========================================
// 2. LAY DANH SACH DON HANG CUA SELLER
// ========================================

$stmt = $conn->prepare(
    "SELECT
        o.order_code,
        o.created_at,
        o.status,
        o.payment_method,
        o.payment_status,
        oi.product_name,
        oi.sku,
        oi.price,
        oi.quantity,
        oi.line_total

     FROM order_items oi

     JOIN orders o
        ON o.id = oi.order_id

     WHERE oi.seller_id = ?

     ORDER BY o.id DESC, oi.id ASC"
);

$stmt->bind_param('i', $sellerId);

$stmt->execute();

$items = $stmt->get_result()
              ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// ========================================
// 3. HIEN THI GIAO DIEN
// ========================================

require __DIR__ . '/../header.php';

?>

<main class="container">

    <section class="section">

        <span class="eyebrow">
            SELLER CENTER
        </span>

        <h1>Đơn hàng của tôi</h1>

        <p>
            Danh sách sản phẩm của bạn
            trong các đơn hàng.
        </p>

        <!-- NUT QUAY LAI -->

        <div class="dashboard-links">

            <a class="btn btn-outline"
               href="<?= e(url('seller/index.php')) ?>">

                <i class="fa-solid fa-arrow-left"></i>

                Quay lại kênh người bán

            </a>

        </div>

        <p>
            Trạng thái đơn hàng do quản trị viên
            cập nhật.
        </p>

        <!-- BANG DANH SACH DON HANG -->

        <div class="table-wrap">

            <table class="manage-table">

                <thead>

                    <tr>

                        <th>Mã đơn / Ngày đặt</th>

                        <th>Sản phẩm</th>

                        <th>Đơn giá</th>

                        <th>Số lượng</th>

                        <th>Thành tiền</th>

                        <th>Thanh toán</th>

                        <th>Trạng thái đơn</th>

                    </tr>

                </thead>

                <tbody>

                <?php if (!$items): ?>

                    <tr>

                        <td colspan="7">

                            Chưa có đơn hàng.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($items as $item): ?>

                        <tr>

                            <!-- MA DON HANG -->

                            <td>

                                <strong>

                                    <?= e($item['order_code']) ?>

                                </strong>

                                <br>

                                <small>

                                    <?= e($item['created_at']) ?>

                                </small>

                            </td>

                            <!-- SAN PHAM -->

                            <td>

                                <?= e($item['product_name']) ?>

                                <br>

                                <small>

                                    <?= e($item['sku']) ?>

                                </small>

                            </td>

                            <!-- DON GIA -->

                            <td>

                                <?= money($item['price']) ?>

                            </td>

                            <!-- SO LUONG -->

                            <td>

                                <?= (int) $item['quantity'] ?>

                            </td>

                            <!-- THANH TIEN -->

                            <td>

                                <?= money($item['line_total']) ?>

                            </td>

                            <!-- TRANG THAI THANH TOAN -->

                            <td>

                                <?= $item['payment_method'] === 'cod'
                                    ? 'COD'
                                    : 'QR Demo' ?>

                                <br>

                                <?= e(paymentStatusText(
                                    $item['payment_status']
                                )) ?>

                            </td>

                            <!-- TRANG THAI DON HANG -->

                            <td>

                                <span class="order-status status-<?= e($item['status']) ?>">

                                    <?= e(orderStatusText(
                                        $item['status']
                                    )) ?>

                                </span>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<?php require __DIR__ . '/../footer.php'; ?>