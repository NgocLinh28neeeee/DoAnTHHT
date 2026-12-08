<?php

require_once __DIR__ . '/../functions.php';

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

            THEN o.id

        END) AS completed_orders,

        COALESCE(SUM(

            CASE

                WHEN o.status = 'completed'

                AND o.payment_status = 'paid'

                THEN oi.quantity

                ELSE 0

            END

        ), 0) AS sold_quantity,

        COALESCE(SUM(

            CASE

                WHEN o.status = 'completed'

                AND o.payment_status = 'paid'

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

require __DIR__ . '/../header.php';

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

        <!-- MENU QUAN LY -->

        <div class="dashboard-links">

            <a class="btn btn-primary"
               href="<?= e(url('quanlysanpham.php')) ?>">

                <i class="fa-solid fa-box"></i>

                Quản lý sản phẩm

            </a>

            <a class="btn btn-outline"
               href="<?= e(url('seller/donhang.php')) ?>">

                <i class="fa-solid fa-cart-shopping"></i>

                Quản lý đơn hàng

            </a>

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

<?php require __DIR__ . '/../footer.php'; ?>