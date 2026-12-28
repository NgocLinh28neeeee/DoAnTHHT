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

    // =========================================
    // 1.0. CHON MON DE MUA
    // Chon mot mon, ca cua hang, hoac tat ca
    // =========================================

    if (in_array($action, ['select', 'select_shop', 'select_all', 'remove_selected'], true)) {

        $on = postText('on') === '1' ? 1 : 0;

        if ($action === 'select') {
            dbRun(
                "UPDATE cart_items SET selected = ?
                 WHERE user_id = ? AND product_id = ? AND variant_id = ?",
                [$on, $userId, postInt('product_id'), postInt('variant_id')]
            );
        } elseif ($action === 'select_shop') {
            dbRun(
                "UPDATE cart_items ci JOIN products p ON p.id = ci.product_id
                 SET ci.selected = ?
                 WHERE ci.user_id = ? AND COALESCE(p.seller_id, 0) = ?",
                [$on, $userId, postInt('seller_id')]
            );
        } elseif ($action === 'select_all') {
            dbRun(
                "UPDATE cart_items SET selected = ? WHERE user_id = ?",
                [$on, $userId]
            );
        } else {
            $removed = dbRun(
                "DELETE FROM cart_items WHERE user_id = ? AND selected = 1",
                [$userId]
            );
            shopMessage($removed > 0
                ? 'Đã xóa các sản phẩm đã chọn.'
                : 'Bạn chưa chọn sản phẩm nào.', $removed < 1);
        }

        redirect('frontend/shopping/giohang.php');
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
            ['add', 'update', 'remove', 'increase', 'decrease', 'change_variant'],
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
            "SELECT p.id, p.name, p.stock, p.seller_id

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

        // Tu mua hang cua minh se lam sai so luong ban va danh gia
        if ((int) $product['seller_id'] === $userId) {

            throw new DomainException(
                'Đây là sản phẩm của shop bạn, không thể tự mua.'
            );
        }

        // Lay ton kho theo phan loai khach chon
        $variants = variantsOf($productId);

        if ($variants) {

            $stockByVariant = array_column($variants, 'stock', 'id');

            // Doi phan loai: phan loai cu co the da bi xoa
            if ($action !== 'change_variant' &&
                !isset($stockByVariant[$variantId])) {

                $conn->rollback();

                shopMessage('Vui lòng chọn phân loại sản phẩm.', true);

                redirect('frontend/products/chitiet.php?id=' . $productId);
            }

            $product['stock'] = $stockByVariant[$variantId] ?? 0;

        } elseif ($action !== 'change_variant') {
            $variantId = 0;
        }

        // =========================================
        // 1.2B. DOI PHAN LOAI NGAY TRONG GIO
        // =========================================

        if ($action === 'change_variant') {

            $newId = postInt('new_variant_id');

            $item = dbRow(
                "SELECT quantity FROM cart_items
                 WHERE user_id = ? AND product_id = ? AND variant_id = ?",
                [$userId, $productId, $variantId]
            );

            if (!$item || !isset(($stockByVariant ?? [])[$newId])) {
                throw new DomainException('Phân loại không hợp lệ.');
            }

            if ($newId !== $variantId) {

                // Phan loai moi co san trong gio thi gop so luong
                $quantity = (int) $item['quantity'] + (int) dbVal(
                    "SELECT quantity FROM cart_items
                     WHERE user_id = ? AND product_id = ? AND variant_id = ?",
                    [$userId, $productId, $newId]
                );

                if ($quantity > min(999, (int) $stockByVariant[$newId])) {
                    throw new DomainException(
                        'Phân loại này không đủ hàng cho số lượng đang chọn.'
                    );
                }

                dbRun(
                    "DELETE FROM cart_items
                     WHERE user_id = ? AND product_id = ? AND variant_id IN (?, ?)",
                    [$userId, $productId, $variantId, $newId]
                );

                dbRun(
                    "INSERT INTO cart_items
                        (user_id, product_id, variant_id, quantity, selected)
                     VALUES (?, ?, ?, ?, 1)",
                    [$userId, $productId, $newId, $quantity]
                );
            }

            $conn->commit();
            shopMessage('Đã đổi phân loại.');
            redirect('frontend/shopping/giohang.php');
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

        // Mua ngay: chi chon mon vua bam. Them vao gio: chon luon mon do.
        if ($buyNow) {
            dbRun(
                "UPDATE cart_items SET selected = 0 WHERE user_id = ?",
                [$userId]
            );
        }

        if ($action === 'add') {
            dbRun(
                "UPDATE cart_items SET selected = 1
                 WHERE user_id = ? AND product_id = ? AND variant_id = ?",
                [$userId, $productId, $variantId]
            );
        }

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

        ci.selected,

        p.category_id,

        COALESCE(p.seller_id, 0) AS seller_id,

        s.name AS shop_name,

        p.name,

        p.sku,

        COALESCE(v.price, p.price) AS price,

        IF(COALESCE(v.price, p.price) = p.price, p.old_price, NULL) AS old_price,

        p.price AS base_price,

        COALESCE(v.image, p.image) AS image,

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

     LEFT JOIN shops s
        ON s.seller_id = p.seller_id

     WHERE ci.user_id = ?

     ORDER BY ci.id DESC"
);

$stmt->bind_param('i', $userId);

$stmt->execute();

$items = $stmt->get_result()
              ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// =========================================
// 3. GOM THEO CUA HANG VA TINH TIEN CAC MON DA CHON
// =========================================

$subtotal = 0;
$selectedCount = 0;     // So mon dang chon
$selectableCount = 0;   // So mon co the chon
$groups = [];

foreach ($items as $item) {

    // Kiem tra san pham con kha dung
    $item['available'] =
        $item['status'] == 1 &&
        $item['quantity'] > 0 &&
        $item['quantity'] <= $item['stock'];

    // Mon het hang thi tu bo chon, khong chan viec mua cac mon khac
    if (!$item['available'] && $item['selected']) {

        dbRun(
            "UPDATE cart_items SET selected = 0
             WHERE user_id = ? AND product_id = ? AND variant_id = ?",
            [$userId, $item['product_id'], $item['variant_id']]
        );

        $item['selected'] = 0;
    }

    $item['line_total'] = $item['price'] * $item['quantity'];

    $item['variants'] = variantsOf($item['product_id']);

    // Cac phan loai khac gia nhau thi ghi gia canh ten
    $item['many_prices'] = count(array_unique(array_map(function ($v) use ($item) {
        return (int) ($v['price'] ?? $item['base_price']);
    }, $item['variants']))) > 1;

    $sellerId = (int) $item['seller_id'];

    if (!isset($groups[$sellerId])) {
        $groups[$sellerId] = [
            'name' => $item['shop_name'] ?? setting('site_name', 'qlbanhang'),
            'items' => [],
            'selectable' => 0,
            'selected' => 0,
            'vouchers' => $sellerId > 0 ? dbAll(
                "SELECT * FROM vouchers
                 WHERE seller_id = ? AND status = 1
                 AND used_count < usage_limit
                 AND CURDATE() BETWEEN start_date AND end_date
                 ORDER BY min_order LIMIT 5",
                [$sellerId]
            ) : []
        ];
    }

    $groups[$sellerId]['items'][] = $item;

    if ($item['available']) {
        $groups[$sellerId]['selectable']++;
        $selectableCount++;
    }

    if ($item['selected']) {
        $groups[$sellerId]['selected']++;
        $selectedCount++;
        $subtotal += $item['line_total'];
    }
}

// O tich chon: moi o la mot form nho, may chu luu lai lua chon
function cartCheck($action, $on, $label, array $fields = [], $disabled = false)
{
    ?>
    <form method="POST" class="cart-check">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <?php foreach ($fields as $name => $value): ?>
            <input type="hidden" name="<?= e($name) ?>" value="<?= (int) $value ?>">
        <?php endforeach; ?>
        <button type="submit" name="on" value="<?= $on ? 0 : 1 ?>"
                role="checkbox" aria-checked="<?= $on ? 'true' : 'false' ?>"
                aria-label="<?= e($label) ?>" <?= $disabled ? 'disabled' : '' ?>>
            <i class="fa-solid fa-check"></i>
        </button>
    </form>
    <?php
}

$allSelected = $selectableCount > 0 && $selectedCount === $selectableCount;

$message = takeShopMessage();

require __DIR__ . '/../giao_dien_chung/header.php';

?>

<main class="container shopping-page">

    <div class="breadcrumb">
        <a href="<?= url() ?>">Trang chủ</a>
        / Giỏ hàng
    </div>

    <?php if ($message): ?>
        <div class="alert <?= $message['error'] ? 'alert-error' : 'alert-success' ?>">
            <?= e($message['text']) ?>
        </div>
    <?php endif; ?>

    <?php if (!$items): ?>

        <!-- GIO HANG TRONG -->

        <div class="shopping-empty">

            <div class="empty-icon">
                <i class="fa-solid fa-cart-shopping"></i>
            </div>

            <h2>Giỏ hàng đang trống</h2>

            <p>Hãy khám phá những sản phẩm dành riêng cho bạn.</p>

            <a class="btn btn-primary" href="<?= url('index.php#products') ?>">
                Khám phá sản phẩm
            </a>

        </div>

    <?php else: ?>

        <!-- =====================================
             4. HANG TIEU DE
        ====================================== -->

        <div class="cart-row cart-head">
            <?php cartCheck('select_all', $allSelected, 'Chọn tất cả sản phẩm', [], $selectableCount < 1); ?>
            <span>Sản phẩm</span>
            <span>Đơn giá</span>
            <span>Số lượng</span>
            <span>Số tiền</span>
            <span>Thao tác</span>
        </div>

        <!-- =====================================
             5. MOI CUA HANG MOT KHUNG
        ====================================== -->

        <?php foreach ($groups as $sellerId => $group): ?>

            <section class="cart-shop">

                <div class="cart-shop-name">

                    <?php cartCheck(
                        'select_shop',
                        $group['selectable'] > 0 && $group['selected'] === $group['selectable'],
                        'Chọn tất cả của ' . $group['name'],
                        ['seller_id' => $sellerId],
                        $group['selectable'] < 1
                    ); ?>

                    <i class="fa-solid fa-store"></i>

                    <?php if ($sellerId > 0): ?>
                        <a href="<?= url('frontend/products/cuahang.php?id=' . $sellerId) ?>">
                            <?= e($group['name']) ?>
                        </a>
                    <?php else: ?>
                        <strong><?= e($group['name']) ?></strong>
                    <?php endif; ?>

                </div>

                <?php foreach ($group['items'] as $item): ?>

                    <?php

                    $image = productImage($item['image']);

                    $productUrl = url(
                        'frontend/products/chitiet.php?id=' . $item['product_id']
                    );

                    $maxQuantity = min(999, (int) $item['stock']);

                    $canUpdate = $item['status'] == 1 && $maxQuantity > 0;

                    $key = [
                        'product_id' => $item['product_id'],
                        'variant_id' => $item['variant_id']
                    ];

                    ?>

                    <article class="cart-row <?= $item['available'] ? '' : 'is-off' ?>">

                        <?php cartCheck(
                            'select', $item['selected'], 'Chọn ' . $item['name'],
                            $key, !$item['available']
                        ); ?>

                        <!-- ANH, TEN, PHAN LOAI -->

                        <div class="cart-product">

                            <a href="<?= e($productUrl) ?>" class="cart-photo">
                                <?php if ($image): ?>
                                    <img src="<?= e($image) ?>" alt="<?= e($item['name']) ?>">
                                <?php else: ?>
                                    <span class="placeholder">Chưa có ảnh</span>
                                <?php endif; ?>
                            </a>

                            <div>

                                <a class="cart-name" href="<?= e($productUrl) ?>">
                                    <?= e($item['name']) ?>
                                </a>

                                <?php if ($item['variants'] && $item['status'] == 1): ?>

                                    <form method="POST" class="cart-variant">

                                        <?= csrfField() ?>

                                        <input type="hidden" name="action" value="change_variant">

                                        <?php foreach ($key as $name => $value): ?>
                                            <input type="hidden" name="<?= $name ?>" value="<?= (int) $value ?>">
                                        <?php endforeach; ?>

                                        <label>
                                            <span>Phân loại hàng</span>
                                            <select name="new_variant_id">

                                                <?php if ($item['variant_name'] === null): ?>
                                                    <option value="" selected disabled>Chọn phân loại</option>
                                                <?php endif; ?>

                                                <?php foreach ($item['variants'] as $v): ?>
                                                    <option value="<?= (int) $v['id'] ?>"
                                                        <?= (int) $v['id'] === (int) $item['variant_id'] ? 'selected' : '' ?>
                                                        <?= $v['stock'] > 0 ? '' : 'disabled' ?>>
                                                        <?= e($v['name']) ?><?= $item['many_prices'] ? ' - ' . money($v['price'] ?? $item['base_price']) : '' ?><?= $v['stock'] > 0 ? '' : ' (hết hàng)' ?>
                                                    </option>
                                                <?php endforeach; ?>

                                            </select>
                                        </label>

                                        <noscript><button type="submit">Đổi</button></noscript>

                                    </form>

                                <?php endif; ?>

                                <?php if (!$item['available']): ?>
                                    <p class="cart-warning">
                                        <?= !$canUpdate
                                            ? 'Sản phẩm đã hết hàng hoặc ngừng bán.'
                                            : 'Chỉ còn ' . $maxQuantity . ' sản phẩm. Hãy giảm số lượng.' ?>
                                    </p>
                                <?php endif; ?>

                            </div>

                        </div>

                        <!-- DON GIA -->

                        <div class="cart-price">
                            <?php if ($item['old_price'] > $item['price']): ?>
                                <del><?= money($item['old_price']) ?></del>
                            <?php endif; ?>
                            <span><?= money($item['price']) ?></span>
                        </div>

                        <!-- SO LUONG -->

                        <div class="cart-quantity">

                            <?php if ($canUpdate): ?>

                                <form method="POST" class="cart-item-form">

                                    <?= csrfField() ?>

                                    <?php foreach ($key as $name => $value): ?>
                                        <input type="hidden" name="<?= $name ?>" value="<?= (int) $value ?>">
                                    <?php endforeach; ?>

                                    <div class="quantity-control">

                                        <button type="submit" name="action" value="decrease"
                                                formnovalidate aria-label="Giảm số lượng"
                                                <?= (int) $item['quantity'] <= 1 ? 'disabled' : '' ?>>−</button>

                                        <input type="number" name="quantity" min="1"
                                               max="<?= $maxQuantity ?>"
                                               value="<?= min($maxQuantity, (int) $item['quantity']) ?>"
                                               aria-label="Số lượng">

                                        <button type="submit" name="action" value="increase"
                                                formnovalidate aria-label="Tăng số lượng"
                                                <?= (int) $item['quantity'] >= $maxQuantity ? 'disabled' : '' ?>>+</button>

                                    </div>

                                    <button type="submit" name="action" value="update"
                                            class="cart-update"
                                            <?= $item['available'] ? 'data-auto' : '' ?>>Cập nhật</button>

                                </form>

                            <?php endif; ?>

                        </div>

                        <!-- SO TIEN -->

                        <strong class="cart-total"><?= money($item['line_total']) ?></strong>

                        <!-- THAO TAC -->

                        <div class="cart-actions">

                            <form method="POST"
                                  onsubmit="return confirm('Xóa sản phẩm khỏi giỏ hàng?')">
                                <?= csrfField() ?>
                                <?php foreach ($key as $name => $value): ?>
                                    <input type="hidden" name="<?= $name ?>" value="<?= (int) $value ?>">
                                <?php endforeach; ?>
                                <button type="submit" name="action" value="remove">Xóa</button>
                            </form>

                            <a href="<?= url('index.php?category=' . (int) $item['category_id']) ?>">
                                Tìm sản phẩm tương tự
                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

                <!-- VOUCHER CUA CUA HANG -->

                <?php if ($group['vouchers']): ?>

                    <details class="cart-vouchers">

                        <summary>
                            <i class="fa-solid fa-ticket"></i>
                            <span>Xem tất cả voucher của shop</span>
                        </summary>

                        <ul>
                            <?php foreach ($group['vouchers'] as $v): ?>
                                <li>
                                    <code><?= e($v['code']) ?></code>
                                    <strong><?= e(voucherText($v)) ?></strong>
                                    <span><?= e(voucherRule($v)) ?></span>
                                    <small>HSD: <?= date('d/m/Y', strtotime($v['end_date'])) ?></small>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <p>Chọn voucher ở bước đặt hàng.</p>

                    </details>

                <?php endif; ?>

            </section>

        <?php endforeach; ?>

        <!-- =====================================
             6. THANH MUA HANG (LUON HIEN O DUOI)
        ====================================== -->

        <div class="cart-bar">

            <?php cartCheck('select_all', $allSelected, 'Chọn tất cả sản phẩm', [], $selectableCount < 1); ?>

            <span class="cart-bar-all">Chọn tất cả (<?= $selectableCount ?>)</span>

            <form method="POST" class="cart-bar-remove"
                  onsubmit="return confirm('Xóa các sản phẩm đã chọn?')">
                <?= csrfField() ?>
                <button type="submit" name="action" value="remove_selected"
                        <?= $selectedCount ? '' : 'disabled' ?>>Xóa mục đã chọn</button>
            </form>

            <p>
                <span>Tổng cộng (<?= $selectedCount ?> sản phẩm):</span>
                <strong><?= money($subtotal) ?></strong>
            </p>

            <?php if ($selectedCount): ?>
                <a class="btn btn-primary" href="<?= url('frontend/shopping/dathang.php') ?>">Mua hàng</a>
            <?php else: ?>
                <button type="button" class="btn btn-primary" disabled>Mua hàng</button>
            <?php endif; ?>

        </div>

    <?php endif; ?>

</main>

<script>
(function () {

    // So luong tu luu (main.js), nen an nut Cap nhat
    document.querySelectorAll('.cart-update[data-auto]').forEach(function (button) {
        button.hidden = true;
    });

    // Doi phan loai la luu ngay
    document.querySelectorAll('.cart-variant select').forEach(function (select) {
        select.addEventListener('change', function () {
            select.form.requestSubmit();
        });
    });

    // Trang tai lai sau moi thao tac: tro ve dung cho dang xem
    const place = 'gio-hang-vi-tri';

    try {

        const top = sessionStorage.getItem(place);

        if (top !== null) {
            sessionStorage.removeItem(place);
            window.scrollTo({ top: Number(top), behavior: 'instant' });
        }

        document.addEventListener('submit', function (event) {
            if (!event.defaultPrevented && event.target.closest('.shopping-page')) {
                sessionStorage.setItem(place, window.scrollY);
            }
        });

    } catch (error) {
        // Trinh duyet chan luu tam thi bo qua
    }

})();
</script>

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>