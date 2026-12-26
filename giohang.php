<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// Chi khach hang duoc mua sam
$user = requireRole('customer');

$userId = (int) $user['id'];

$pageTitle = 'Giỏ hàng của tôi';

// =========================================
// 1. XU LY CAC THAO TAC GIO HANG
// =========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');

    $buyNow = $action === 'buy';

    if ($buyNow) {
        $action = 'add';
    }

    $productId = filter_var(
        postText('product_id'),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    // Phan loai (mau sac, kich thuoc), 0 = khong co
    $variantId = postInt('variant_id');

    if (
        !$productId ||
        !in_array(
            $action,
            ['add', 'update', 'remove', 'increase', 'decrease'],
            true
        )
    ) {

        shopMessage('Yêu cầu không hợp lệ.', true);

        redirect('frontend/shopping/giohang.php');
    }

    try {

        $conn->begin_transaction();

        // Khoa tai khoan de tranh cap nhat dong thoi
        $stmt = $conn->prepare(
            "SELECT id FROM users
             WHERE id = ? FOR UPDATE"
        );

        $stmt->bind_param('i', $userId);

        $stmt->execute();

        $stmt->get_result();

        $stmt->close();

        // =========================================
        // 1.1. XOA SAN PHAM
        // =========================================

        if ($action === 'remove') {

            $stmt = $conn->prepare(
                "DELETE FROM cart_items
                 WHERE user_id = ?
                 AND product_id = ?
                 AND variant_id = ?"
            );

            $stmt->bind_param(
                'iii',
                $userId,
                $productId,
                $variantId
            );

            $stmt->execute();

            $stmt->close();

            $conn->commit();

            shopMessage(
                'Đã xóa sản phẩm khỏi giỏ hàng.'
            );

            redirect('frontend/shopping/giohang.php');
        }

        // =========================================
        // 1.2. KIEM TRA SAN PHAM
        // =========================================

        $stmt = $conn->prepare(
            "SELECT p.id, p.name, p.stock

             FROM products p

             JOIN categories c
                ON c.id = p.category_id

             WHERE p.id = ?

             AND " . visibleSql() . "

             FOR UPDATE"
        );

        $stmt->bind_param('i', $productId);

        $stmt->execute();

        $product = $stmt->get_result()
                        ->fetch_assoc();

        $stmt->close();

        if (!$product) {

            throw new DomainException(
                'Sản phẩm không còn được kinh doanh.'
            );
        }

        // Lay ton kho theo phan loai khach chon
        $variants = variantsOf($productId);

        if ($variants) {

            $stockByVariant = array_column($variants, 'stock', 'id');

            if (!isset($stockByVariant[$variantId])) {

                $conn->rollback();

                shopMessage('Vui lòng chọn phân loại sản phẩm.', true);

                redirect('frontend/products/chitiet.php?id=' . $productId);
            }

            $product['stock'] = $stockByVariant[$variantId];

        } else {

            $variantId = 0;
        }

        // =========================================
        // 1.3. LAY SO LUONG TRONG GIO HANG
        // =========================================

        $stmt = $conn->prepare(
            "SELECT quantity

             FROM cart_items

             WHERE user_id = ?

             AND product_id = ?

             AND variant_id = ?"
        );

        $stmt->bind_param(
            'iii',
            $userId,
            $productId,
            $variantId
        );

        $stmt->execute();

        $existing = $stmt->get_result()
                         ->fetch_assoc();

        $stmt->close();

        if ($action !== 'add' && !$existing) {

            throw new DomainException(
                'Sản phẩm chưa có trong giỏ hàng.'
            );
        }

        // =========================================
        // 1.4. TU DONG TANG GIAM SO LUONG
        // =========================================

        if (
            in_array(
                $action,
                ['increase', 'decrease'],
                true
            )
        ) {

            $limit = min(
                999,
                (int) $product['stock']
            );

            if ($limit < 1) {

                throw new DomainException(
                    'Sản phẩm đã hết hàng.'
                );
            }

            // Nhan nut + thi tang 1
            // Nhan nut - thi giam 1

            $step = $action === 'increase'
                ? 1 : -1;

            $quantity = max(
                1,
                min(
                    $limit,
                    (int) $existing['quantity'] + $step
                )
            );

        } else {

            // Nhap so luong truc tiep hoac them san pham

            $quantity = filter_var(
                postText('quantity'),
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                        'max_range' => 999
                    ]
                ]
            );

            if ($quantity === false) {

                throw new DomainException(
                    'Số lượng phải từ 1 đến 999.'
                );
            }

            // Cong don neu them san pham da co

            if ($action === 'add') {

                $quantity += (int) (
                    $existing['quantity'] ?? 0
                );
            }
        }

        // =========================================
        // 1.5. KIEM TRA TON KHO
        // =========================================

        if ($quantity > (int) $product['stock']) {

            throw new DomainException(
                'Số lượng trong giỏ vượt quá tồn kho.'
            );
        }

        if ($quantity > 999) {

            throw new DomainException(
                'Mỗi sản phẩm tối đa 999 đơn vị trong giỏ.'
            );
        }

        // =========================================
        // 1.6. CAP NHAT MYSQL
        // =========================================

        if ($existing) {

            // Cap nhat san pham da co

            $stmt = $conn->prepare(
                "UPDATE cart_items

                 SET quantity = ?

                 WHERE user_id = ?

                 AND product_id = ?

                 AND variant_id = ?"
            );

            $stmt->bind_param(
                'iiii',
                $quantity,
                $userId,
                $productId,
                $variantId
            );

        } else {

            // Them san pham moi

            $stmt = $conn->prepare(
                "INSERT INTO cart_items
                 (
                    user_id,
                    product_id,
                    variant_id,
                    quantity
                 )

                 VALUES (?, ?, ?, ?)"
            );

            $stmt->bind_param(
                'iiii',
                $userId,
                $productId,
                $variantId,
                $quantity
            );
        }

        $stmt->execute();

        $stmt->close();

        $conn->commit();

        // =========================================
        // 1.7. CHUYEN TRANG
        // =========================================

        if ($buyNow) {

            redirect('frontend/shopping/dathang.php');
        }

        shopMessage(
            $action === 'add'
                ? 'Đã thêm sản phẩm vào giỏ hàng.'
                : 'Đã cập nhật số lượng.'
        );

        redirect('frontend/shopping/giohang.php');

    } catch (DomainException $ex) {

        $conn->rollback();

        shopMessage(
            $ex->getMessage(),
            true
        );

        redirect('frontend/shopping/giohang.php');

    } catch (mysqli_sql_exception $ex) {

        $conn->rollback();

        error_log($ex->getMessage());

        shopMessage(
            'Không thể cập nhật giỏ hàng.',
            true
        );

        redirect('frontend/shopping/giohang.php');
    }
}

// =========================================
// 2. LAY DANH SACH GIO HANG
// =========================================

$stmt = $conn->prepare(
    "SELECT

        ci.product_id,

        ci.variant_id,

        v.name AS variant_name,

        ci.quantity,

        p.name,

        p.sku,

        p.price,

        p.old_price,

        p.image,

        IF(ci.variant_id > 0, COALESCE(v.stock, 0),
            IF(EXISTS (SELECT 1 FROM product_variants pv
                WHERE pv.product_id = p.id), 0, p.stock)) AS stock,

        " . visibleSql() . " AS status,

        c.name AS category_name,

        1 AS category_status

     FROM cart_items ci

     JOIN products p
        ON ci.product_id = p.id

     JOIN categories c
        ON p.category_id = c.id

     LEFT JOIN product_variants v
        ON v.id = ci.variant_id AND v.product_id = p.id

     WHERE ci.user_id = ?

     ORDER BY ci.id DESC"
);

$stmt->bind_param('i', $userId);

$stmt->execute();

$items = $stmt->get_result()
              ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// =========================================
// 3. TINH TONG TIEN GIO HANG
// =========================================

$subtotal = 0;

$totalQuantity = 0;

$hasUnavailable = false;

foreach ($items as &$item) {

    // Kiem tra san pham con kha dung

    $item['available'] =

        $item['status'] == 1 &&

        $item['category_status'] == 1 &&

        $item['quantity'] > 0 &&

        $item['quantity'] <= $item['stock'];

    // Thanh tien cua tung san pham

    $item['line_total'] =

        $item['price'] * $item['quantity'];

    // Tong so luong

    $totalQuantity += (int) $item['quantity'];

    // Tong tien cac san pham hop le

    if ($item['available']) {

        $subtotal += $item['line_total'];

    } else {

        $hasUnavailable = true;
    }
}

unset($item);

// Lay thong bao

$message = takeShopMessage();

// Goi Header

require __DIR__ . '/../giao_dien_chung/header.php';

?>

<!-- =========================================
     4. CSS BO SUNG
========================================= -->

<style>

    .quantity-control button:disabled {

        opacity: 0.4;

        cursor: not-allowed;
    }

    .cart-item-form {

        display: flex;

        align-items: center;

        flex-wrap: wrap;

        gap: 10px;
    }

    .cart-line-total strong {

        transition: color 0.2s ease;
    }

</style>

<!-- =========================================
     5. GIAO DIEN GIO HANG
========================================= -->

<main class="container shopping-page">

    <!-- DUONG DAN -->

    <div class="breadcrumb">

        <a href="<?= url() ?>">

            Trang chủ

        </a>

        / Giỏ hàng

    </div>

    <!-- TIEN TRINH MUA HANG -->

    <div class="checkout-steps">

        <div class="checkout-step active">

            <span>01</span>

            Giỏ hàng

        </div>

        <div class="checkout-step">

            <span>02</span>

            Đặt hàng

        </div>

        <div class="checkout-step">

            <span>03</span>

            Hoàn tất

        </div>

    </div>

    <!-- TIEU DE -->

    <div class="section-heading">

        <div>

            <span class="eyebrow">

                YOUR SHOPPING BAG

            </span>

            <h2>Giỏ hàng của bạn</h2>

            <p>

                <?= $totalQuantity ?>
                sản phẩm theo số lượng

            </p>

        </div>

        <a href="<?= url('index.php#products') ?>">

            Tiếp tục mua sắm →

        </a>

    </div>

    <!-- THONG BAO -->

    <?php if ($message): ?>

        <div class="alert
            <?= $message['error']
                ? 'alert-error'
                : 'alert-success' ?>">

            <?= e($message['text']) ?>

        </div>

    <?php endif; ?>

    <!-- =====================================
         6. GIO HANG TRONG
    ====================================== -->

    <?php if (!$items): ?>

        <div class="shopping-empty">

            <div class="empty-icon">

                <i class="fa-solid fa-cart-shopping"></i>

            </div>

            <h2>Giỏ hàng đang trống</h2>

            <p>

                Hãy khám phá những sản phẩm
                dành riêng cho bạn.

            </p>

            <a class="btn btn-primary"

               href="<?= url('index.php#products') ?>">

                Khám phá sản phẩm

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        </div>

    <?php else: ?>

        <div class="cart-layout">

            <!-- =================================
                 7. DANH SACH SAN PHAM
            ================================== -->

            <div class="cart-list">

                <?php foreach ($items as $item): ?>

                    <?php

                    $image = productImage(
                        $item['image']
                    );

                    $productUrl = url(
                        'frontend/products/chitiet.php?id='
                        . $item['product_id']
                    );

                    $maxQuantity = min(
                        999,
                        (int) $item['stock']
                    );

                    $canUpdate =

                        $item['status'] == 1 &&

                        $item['category_status'] == 1 &&

                        $maxQuantity > 0;

                    ?>

                    <article class="cart-item">

                        <!-- HINH ANH SAN PHAM -->

                        <a href="<?= e($productUrl) ?>"

                           class="cart-image">

                            <?php if ($image): ?>

                                <img

                                    src="<?= e($image) ?>"

                                    alt="<?= e($item['name']) ?>">

                            <?php else: ?>

                                <span class="placeholder">

                                    Chưa có ảnh

                                </span>

                            <?php endif; ?>

                        </a>

                        <!-- THONG TIN SAN PHAM -->

                        <div class="cart-item-info">

                            <span class="product-category">

                                <?= e($item['category_name']) ?>

                            </span>

                            <h3>

                                <a href="<?= e($productUrl) ?>">

                                    <?= e($item['name']) ?>

                                </a>

                            </h3>

                            <small>

                                Mã: <?= e($item['sku']) ?>

                                <?php if ($item['variant_name'] !== null): ?>
                                    | Phân loại: <?= e($item['variant_name']) ?>
                                <?php endif; ?>

                            </small>

                            <!-- DON GIA -->

                            <div class="price-row">

                                <strong>

                                    <?= money($item['price']) ?>

                                </strong>

                            </div>

                            <!-- CANH BAO TON KHO -->

                            <?php if (!$item['available']): ?>

                                <p class="cart-warning">

                                    Sản phẩm không còn khả dụng
                                    hoặc số lượng vượt tồn kho.

                                </p>

                            <?php endif; ?>

                            <!-- =========================
                                 FORM CAP NHAT SO LUONG
                            ========================== -->

                            <form method="POST"

                                  class="cart-item-form">

                                <!-- CSRF -->

                                <input

                                    type="hidden"

                                    name="csrf_token"

                                    value="<?= e(csrfToken()) ?>">

                                <!-- ID SAN PHAM -->

                                <input

                                    type="hidden"

                                    name="product_id"

                                    value="<?= (int) $item['product_id'] ?>">

                                <input
                                    type="hidden"
                                    name="variant_id"
                                    value="<?= (int) $item['variant_id'] ?>">

                                <?php if ($canUpdate): ?>

                                    <div class="quantity-control">

                                        <!-- NUT GIAM SO LUONG -->

                                        <button

                                            type="submit"

                                            name="action"

                                            value="decrease"

                                            formnovalidate

                                            aria-label="Giảm số lượng"

                                            <?= (int) $item['quantity'] <= 1
                                                ? 'disabled'
                                                : '' ?>>

                                            −

                                        </button>

                                        <!-- SO LUONG SAN PHAM -->

                                        <input

                                            type="number"

                                            name="quantity"

                                            min="1"

                                            max="<?= $maxQuantity ?>"

                                            value="<?= min(
                                                $maxQuantity,
                                                (int) $item['quantity']
                                            ) ?>"

                                            aria-label="Số lượng">

                                        <!-- NUT TANG SO LUONG -->

                                        <button

                                            type="submit"

                                            name="action"

                                            value="increase"

                                            formnovalidate

                                            aria-label="Tăng số lượng"

                                            <?= (int) $item['quantity'] >= $maxQuantity
                                                ? 'disabled'
                                                : '' ?>>

                                            +

                                        </button>

                                    </div>

                                    <!-- NUT CAP NHAT DU PHONG -->

                                    <button

                                        type="submit"

                                        name="action"

                                        value="update"

                                        class="cart-update">

                                        Cập nhật

                                    </button>

                                <?php endif; ?>

                                <!-- NUT XOA SAN PHAM -->

                                <button

                                    type="submit"

                                    name="action"

                                    value="remove"

                                    formnovalidate

                                    class="cart-remove"

                                    onclick="return confirm(
                                        'Xóa sản phẩm khỏi giỏ hàng?'
                                    )">

                                    <i class="fa-regular fa-trash-can"></i>

                                    Xóa

                                </button>

                            </form>

                        </div>

                        <!-- THANH TIEN -->

                        <div class="cart-line-total">

                            <small>Thành tiền</small>

                            <strong>

                                <?= money($item['line_total']) ?>

                            </strong>

                            <?php if (!$item['available']): ?>

                                <small>

                                    Chưa tính vào tổng

                                </small>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

            <!-- =================================
                 8. TOM TAT GIO HANG
            ================================== -->

            <aside class="order-summary">

                <span class="eyebrow">

                    ORDER SUMMARY

                </span>

                <h2>Tóm tắt giỏ hàng</h2>

                <!-- TONG SO LUONG -->

                <div class="summary-row">

                    <span>Số lượng</span>

                    <strong>

                        <?= $totalQuantity ?>

                    </strong>

                </div>

                <!-- TAM TINH -->

                <div class="summary-row">

                    <span>Tạm tính hợp lệ</span>

                    <strong>

                        <?= money($subtotal) ?>

                    </strong>

                </div>

                <!-- PHI VAN CHUYEN -->

                <div class="summary-row">

                    <span>Phí vận chuyển</span>

                    <small>

                        Tính khi đặt hàng

                    </small>

                </div>

                <!-- TONG TIEN -->

                <div class="summary-total">

                    <span>Tổng tiền hàng</span>

                    <strong>

                        <?= money($subtotal) ?>

                    </strong>

                </div>

                <!-- CANH BAO SAN PHAM -->

                <?php if ($hasUnavailable): ?>

                    <div class="alert alert-error">

                        Vui lòng cập nhật hoặc xóa
                        sản phẩm không còn khả dụng.

                    </div>

                <?php endif; ?>

                <!-- NUT DAT HANG -->

                <?php if (!$hasUnavailable): ?>

                    <a

                        class="btn btn-primary checkout-button"

                        href="<?= url('frontend/shopping/dathang.php') ?>">

                        Tiến hành đặt hàng

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                <?php else: ?>

                    <button

                        class="btn btn-primary checkout-button"

                        disabled>

                        Kiểm tra lại giỏ hàng

                    </button>

                <?php endif; ?>

                <p class="summary-note">

                    Giá và số lượng sẽ được kiểm tra lại
                    khi xác nhận đặt hàng.

                </p>

                <!-- TIEP TUC MUA SAM -->

                <a

                    class="continue-shopping"

                    href="<?= url('index.php#products') ?>">

                    <i class="fa-solid fa-arrow-left"></i>

                    Tiếp tục mua sắm

                </a>

            </aside>

        </div>

    <?php endif; ?>

</main>

<!-- =========================================
     9. TU DONG CAP NHAT KHI NHAP SO LUONG
========================================= -->

<script>

document.querySelectorAll('.cart-item-form')
    .forEach(function (form) {

        const input = form.querySelector(
            'input[name="quantity"]'
        );

        const update = form.querySelector(
            'button[value="update"]'
        );

        if (
            !input ||
            !update ||
            typeof form.requestSubmit !== 'function'
        ) {
            return;
        }

        // Ham tu dong luu so luong

        function saveQuantity(event) {

            // Ngan xu ly trung voi main.js

            event.stopImmediatePropagation();

            // Kiem tra so luong hop le

            if (!input.checkValidity()) {

                input.reportValidity();

                return;
            }

            // Khong gui neu so luong khong thay doi

            if (input.value === input.defaultValue) {

                return;
            }

            // Tranh gui nhieu lan

            if (form.dataset.submitting === '1') {

                return;
            }

            form.dataset.submitting = '1';

            // Gui yeu cau cap nhat toi PHP

            form.requestSubmit(update);
        }

        // Tu dong luu khi nhap xong so luong

        form.addEventListener(
            'change',
            function (event) {

                if (event.target === input) {

                    saveQuantity(event);
                }

            },
            true
        );

        // Tu dong luu khi nhan Enter

        form.addEventListener(
            'keydown',
            function (event) {

                if (
                    event.target === input &&
                    event.key === 'Enter'
                ) {

                    event.preventDefault();

                    saveQuantity(event);
                }

            },
            true
        );

        // An nut cap nhat thu cong

        update.hidden = true;

        update.style.display = 'none';

    });

</script>

<!-- GOI FOOTER -->

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>
