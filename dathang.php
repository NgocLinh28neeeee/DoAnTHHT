<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';
require_once __DIR__ . '/../giao_dien_chung/diachi.php';

$user = requireRole('customer');

$userId = (int) $user['id'];

$pageTitle = 'Đặt hàng';

$error = '';
$quote = null;

$name = $user['fullname'];
$phone = $user['phone'] ?? '';
$address = $user['address'] ?? '';
$note = '';
$code = '';

$addresses = savedAddresses($userId);
$notice = '';
$action = '';

// Noi dung form dia chi khi luu bi loi, de khach khong phai nhap lai
$addressDraft = null;
$addressError = '';

if ($addresses) {
    $name = $addresses[0]['receiver_name'];
    $phone = $addresses[0]['phone'];
    $address = $addresses[0]['address'];

} elseif ($last = dbRow(
    "SELECT receiver_name, receiver_phone, receiver_address
     FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 1",
    [$userId]
)) {

    // Chua luu dia chi nao nhung da tung mua: lay tu don gan nhat
    $name = $last['receiver_name'];
    $phone = $last['receiver_phone'];
    $address = $last['receiver_address'];
}

$payMethods = array_keys(array_filter([
    'cod' => setting('pay_cod', '1') === '1',
    'online' => setting('pay_online', '1') === '1'
]));

// Vi luon co san; du so du hay khong thi kiem tra luc dat hang
$payMethods[] = 'wallet';
$balance = walletBalance($userId);

$paymentMethod = $payMethods[0] ?? 'cod';

$shipMethod = 'standard';

// Giai phong cac don demo da het han
expireDemoPayments();

// ==============================
// 1. NHAN THONG TIN TU FORM
// ==============================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $name = postText('receiver_name');
    $phone = postText('receiver_phone');
    $address = postText('receiver_address');
    $note = postText('note');
    $code = strtoupper(postText('voucher_code'));

    $action = postText('action');

    $paymentMethod = postText('payment_method');

    if ($paymentMethod === '') {
        $paymentMethod = $payMethods[0] ?? 'cod';
    }

    $shipMethod = postText('shipping_method');

    if (!isset(shippingOptions()[$shipMethod])) {
        $shipMethod = 'standard';
    }

    // ==============================
    // 1B. LUU DIA CHI NHAN HANG
    // ==============================

    if ($action === 'save_address') {

        try {

            $conn->begin_transaction();

            $savedRow = saveAddress($userId, postedAddress());

            $conn->commit();

            // Giao den dia chi vua luu
            $name = $savedRow['receiver_name'];
            $phone = $savedRow['phone'];
            $address = $savedRow['address'];

            $addresses = savedAddresses($userId);
            $notice = 'Đã lưu địa chỉ.';

        } catch (DomainException $ex) {
            $conn->rollback();
            $addressError = $ex->getMessage();
            $addressDraft = postedAddress();
        }
    }

    // ==============================
    // 2. XAC NHAN DAT HANG COD
    // ==============================

    if ($action === 'place_order') {

        $inTransaction = false;

        try {

            checkReceiver($name, $phone, $address);

            if (mb_strlen($note) > 500) {

                throw new DomainException(
                    'Ghi chú tối đa 500 ký tự.'
                );
            }

            if (!in_array(
                $paymentMethod,
                $payMethods,
                true
            )) {

                throw new DomainException(
                    'Phương thức thanh toán không hợp lệ.'
                );
            }

            if ($paymentMethod === 'online') {
                demoChecksumKey();
            }

            $conn->begin_transaction();
            $inTransaction = true;

            // Khoa tai khoan de tranh dat hang dong thoi
            $stmt = $conn->prepare(
                "SELECT id FROM users
                 WHERE id = ?
                 AND status = 1
                 AND role IN ('customer', 'seller')
                 FOR UPDATE"
            );

            $stmt->bind_param('i', $userId);
            $stmt->execute();

            $active = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$active) {
                throw new DomainException(
                    'Tài khoản không còn khả dụng.'
                );
            }

            // Tinh lai gia, ton kho, voucher
            $quote = checkoutQuote(
                $userId, $code, true, $shipMethod
            );

            $signature = checkoutSignature($quote);

            $savedSignature =
                $_SESSION['checkout_quote'] ?? '';

            if (!hash_equals($savedSignature, $signature) ||
                !hash_equals(
                    $savedSignature,
                    postText('quote_signature')
                )) {

                throw new DomainException(
                    'Thông tin đơn hàng đã thay đổi. Vui lòng kiểm tra tổng tiền và xác nhận lại.'
                );
            }

            // Ma don ngan, vi du DH261226K7M4P: ngay dat va 5 ky tu ngau nhien.
            // Bo cac ky tu de doc nham: 0, O, 1, I, L
            do {
                $orderCode = 'DH' . date('ymd');

                for ($i = 0; $i < 5; $i++) {
                    $orderCode .= '23456789ABCDEFGHJKMNPQRSTUVWXYZ'[random_int(0, 30)];
                }
            } while (dbVal(
                "SELECT 1 FROM orders WHERE order_code = ? LIMIT 1", [$orderCode]
            ));

            $subtotal = $quote['subtotal'];
            $shipping = $quote['shipping'];
            $discount = $quote['discount'];

            // Tra bang vi cung la tra truc tuyen, khac o noi tru tien
            $savedMethod = $paymentMethod === 'cod' ? 'cod' : 'online';
            $total = $quote['total'];
            $voucherId = $quote['voucher_id'];
            $voucherCode = $quote['voucher_code'];

            // Luu don hang
            $stmt = $conn->prepare(
                "INSERT INTO orders
                (order_code, user_id, receiver_name,
                 receiver_phone, receiver_address, note,
                 subtotal, shipping_fee, discount_amount,
                 total, voucher_id, voucher_code,
                 payment_method, shipping_method,
                 payment_status, status)
                VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                 'unpaid', 'pending')"
            );

            $stmt->bind_param(
                'sissssiiiiisss',
                $orderCode,
                $userId,
                $name,
                $phone,
                $address,
                $note,
                $subtotal,
                $shipping,
                $discount,
                $total,
                $voucherId,
                $voucherCode,
                $savedMethod,
                $shipMethod
            );

            $stmt->execute();

            $orderId = $conn->insert_id;

            $stmt->close();

            // Luu tung san pham cua don hang
            $detail = $conn->prepare(
                "INSERT INTO order_items
                (order_id, product_id, variant_id, seller_id,
                 product_name, sku, image,
                 price, quantity, line_total)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            foreach ($quote['items'] as $item) {

                $productId = (int) $item['product_id'];
                $variantId = (int) $item['variant_id'];
                $sellerId = $item['seller_id'];
                $productName = $item['name'];
                $sku = $item['sku'];
                $image = $item['image'];
                $price = (int) $item['price'];
                $qty = (int) $item['quantity'];
                $lineTotal = $item['line_total'];

                $detail->bind_param(
                    'iiiisssiii',
                    $orderId,
                    $productId,
                    $variantId,
                    $sellerId,
                    $productName,
                    $sku,
                    $image,
                    $price,
                    $qty,
                    $lineTotal
                );

                $detail->execute();

                // Tru ton kho, tu bao loi neu khong du
                changeStock(
                    $productId, $variantId, -$qty, 'Đơn ' . $orderCode
                );
            }

            // Moi cua hang xu ly phan don cua minh
            dbRun(
                "INSERT INTO order_fulfilments (order_id, seller_id)
                 SELECT DISTINCT order_id, COALESCE(seller_id, 0)
                 FROM order_items WHERE order_id = ?",
                [(int) $orderId]
            );

            $detail->close();

            // Tang luot su dung voucher
            if ($voucherId !== null) {

                $stmt = $conn->prepare(
                    "UPDATE vouchers
                     SET used_count = used_count + 1
                     WHERE id = ?
                     AND used_count < usage_limit"
                );

                $stmt->bind_param('i', $voucherId);
                $stmt->execute();

                if ($stmt->affected_rows !== 1) {

                    throw new DomainException(
                        'Voucher đã hết lượt sử dụng.'
                    );
                }

                $stmt->close();
            }

            // Chi xoa khoi gio cac mon vua mua, mon chua chon van con
            $stmt = $conn->prepare(
                "DELETE FROM cart_items
                 WHERE user_id = ? AND selected = 1"
            );

            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->close();

            // Khoi tao giao dich thanh toan truc tuyen
            if ($paymentMethod === 'online') {

                createDemoPayment(
                    (int) $orderId,
                    (int) $total
                );

            // Tra bang vi: tru tien ngay, khong du thi huy ca viec tao don
            } elseif ($paymentMethod === 'wallet') {

                payOrderByWallet($userId, $orderId, $orderCode, $total);
            }

            // Hoan tat giao dich
            $conn->commit();
            $inTransaction = false;

            unset($_SESSION['checkout_quote']);

            if ($paymentMethod === 'online') {

                redirect(
                    'frontend/thanh_toan/thanhtoan.php?id=' . $orderId
                );

            }

            shopMessage(
                'Đặt hàng thành công! Mã đơn: '
                . $orderCode
            );

            redirect('frontend/shopping/donhang.php?id=' . $orderId);

        } catch (DomainException $ex) {

            if ($inTransaction) {
                $conn->rollback();
            }

            $error = $ex->getMessage();

        } catch (Throwable $ex) {

            if ($inTransaction) {
                $conn->rollback();
            }

            error_log($ex->getMessage());

            $error = 'Không thể tạo đơn hàng. Vui lòng thử lại.';
        }
    }
}

// ==============================
// 3. TINH TIEN DE HIEN THI
// ==============================

$signature = '';

try {

    $quote = checkoutQuote($userId, $code, false, $shipMethod);

    $signature = checkoutSignature($quote);

    $_SESSION['checkout_quote'] = $signature;

} catch (DomainException $ex) {

    $error = $ex->getMessage();

    unset($_SESSION['checkout_quote']);

    // Neu voucher sai, van hien thi gio hang
    try {
        $quote = checkoutQuote($userId, '', false, $shipMethod);
    } catch (DomainException $cartError) {
        $quote = null;
        $error = $cartError->getMessage();
    }
}

// ==============================
// 4. DU LIEU CHI DE HIEN THI
// ==============================

$groups = [];
$itemCount = 0;

if ($quote) {

    // Gia cu, ten phan loai va ten shop cua cac mon dang mua
    $details = [];

    foreach (dbAll(
        "SELECT ci.product_id, ci.variant_id, p.name,
                IF(COALESCE(v.price, p.price) = p.price, p.old_price, NULL) AS old_price,
                v.name AS variant_name, s.name AS shop_name
         FROM cart_items ci
         JOIN products p ON p.id = ci.product_id
         LEFT JOIN product_variants v
            ON v.id = ci.variant_id AND v.product_id = p.id
         LEFT JOIN shops s ON s.seller_id = p.seller_id
         WHERE ci.user_id = ? AND ci.selected = 1",
        [$userId]
    ) as $row) {
        $details[$row['product_id'] . '-' . $row['variant_id']] = $row;
    }

    // Gom san pham theo cua hang
    foreach ($quote['items'] as $item) {

        $row = $details[$item['product_id'] . '-' . $item['variant_id']] ?? [];

        $item['title'] = $row['name'] ?? $item['name'];
        $item['variant_name'] = $row['variant_name'] ?? null;
        $item['old_price'] = (int) ($row['old_price'] ?? 0);

        $sellerId = (int) $item['seller_id'];

        $groups[$sellerId]['name'] = $row['shop_name']
            ?? setting('site_name', 'qlbanhang');
        $groups[$sellerId]['items'][] = $item;

        $itemCount += (int) $item['quantity'];
    }
}

// Dia chi mac dinh, de biet khi nao hien nhan "Mac dinh"
$default = null;

foreach ($addresses as $a) {
    if ($a['is_default']) {
        $default = $a;
        break;
    }
}

$isDefault = $default &&
    $default['receiver_name'] === $name &&
    $default['phone'] === $phone &&
    $default['address'] === $address;

// Lan dau mua, chua co dia chi: mo san bang nhap dia chi
$needAddress = $name === '' || $phone === '' || $address === '';
$openAddress = $addressDraft || ($needAddress && $action === '');

$payLabels = [
    'cod' => ['Thanh toán khi nhận hàng', 'Trả tiền mặt cho người giao khi nhận hàng.'],
    'online' => ['Chuyển khoản bằng mã QR', 'Quét mã bằng điện thoại và xác nhận trên Ngân hàng Demo.'],
    'wallet' => [walletName(), 'Trừ thẳng vào số dư ví khi đặt hàng.']
];

// Khong du so du thi khong chon duoc vi
$walletOk = $quote && $balance >= $quote['total'] && $quote['total'] > 0;

if ($paymentMethod === 'wallet' && !$walletOk) {
    $paymentMethod = $payMethods[0];
}

require __DIR__ . '/../giao_dien_chung/header.php';
?>

<main class="container shopping-page">

    <div class="breadcrumb">
        <a href="<?= url() ?>">Trang chủ</a>
        / <a href="<?= url('frontend/shopping/giohang.php') ?>">Giỏ hàng</a>
        / Đặt hàng
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <?php if ($notice): ?>
        <div class="alert alert-success">
            <?= e($notice) ?>
        </div>
    <?php endif; ?>

    <?php if (!$quote): ?>

        <div class="shopping-empty">

            <h2>Chưa thể đặt hàng</h2>

            <p>Vui lòng kiểm tra lại giỏ hàng.</p>

            <a class="btn btn-primary"
               href="<?= url('frontend/shopping/giohang.php') ?>">
                Quay lại giỏ hàng
            </a>

        </div>

    <?php else: ?>

        <form method="POST" id="checkoutForm">

            <?= csrfField() ?>

            <input type="hidden"
                   name="quote_signature"
                   value="<?= e($signature) ?>">

            <!-- Nut an: nhan Enter thi chi tinh lai tien, khong dat hang -->
            <button type="submit" name="action" value="preview" formnovalidate hidden></button>

            <!-- ========================================
                 1. DIA CHI NHAN HANG
            ======================================== -->

            <section class="co-card co-address">

                <h2>
                    <i class="fa-solid fa-location-dot"></i>
                    Địa chỉ nhận hàng
                </h2>

                <input type="hidden" name="receiver_name" value="<?= e($name) ?>">
                <input type="hidden" name="receiver_phone" value="<?= e($phone) ?>">
                <input type="hidden" name="receiver_address" value="<?= e($address) ?>">

                <div class="co-chosen">

                    <?php if ($needAddress): ?>

                        <span>Bạn chưa có địa chỉ nhận hàng.</span>

                    <?php else: ?>

                        <span class="co-receiver" translate="no">
                            <strong id="showName"><?= e($name . ' ' . $phone) ?></strong>
                            <span id="showAddress"><?= e($address) ?></span>
                        </span>

                        <span class="co-default" id="showDefault"
                              <?= $isDefault ? '' : 'hidden' ?>>Mặc định</span>

                    <?php endif; ?>

                    <button type="button" class="co-change" id="addressOpen">
                        <?= $needAddress ? 'Thêm địa chỉ' : 'Thay đổi' ?>
                    </button>

                </div>

                <!-- BANG DIA CHI: danh sach, va form them hoac sua -->

                <dialog class="voucher-dialog address-dialog" id="addressDialog"
                        aria-label="Địa chỉ nhận hàng" autofocus>

                    <!-- DANH SACH -->

                    <div class="address-view" id="addressList">

                        <header>
                            <h2>Địa chỉ của tôi</h2>
                            <button type="button" id="addressClose" aria-label="Đóng">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </header>

                        <div class="address-items">

                            <?php foreach ($addresses as $a): ?>

                                <div>

                                    <label>

                                        <input type="radio" name="address_pick"
                                               value="<?= (int) $a['id'] ?>"
                                               data-name="<?= e($a['receiver_name']) ?>"
                                               data-phone="<?= e($a['phone']) ?>"
                                               data-address="<?= e($a['address']) ?>"
                                               data-default="<?= (int) $a['is_default'] ?>"
                                               <?= $a['receiver_name'] === $name && $a['phone'] === $phone
                                                   && $a['address'] === $address ? 'checked' : '' ?>>

                                        <span>
                                            <span class="address-who" translate="no">
                                                <strong><?= e($a['receiver_name']) ?></strong>
                                                <span><?= e($a['phone']) ?></span>
                                            </span>
                                            <span translate="no"><?= e($a['address']) ?></span>
                                            <span class="address-tags">
                                                <?php if ($a['is_default']): ?>
                                                    <b class="co-default">Mặc định</b>
                                                <?php endif; ?>
                                                <?php if ($a['kind']): ?>
                                                    <b><?= addressKind($a['kind']) ?></b>
                                                <?php endif; ?>
                                            </span>
                                        </span>

                                    </label>

                                    <button type="button" class="co-change"
                                            data-edit="<?= e(json_encode(addressParts($a), JSON_UNESCAPED_UNICODE)) ?>">
                                        Cập nhật
                                    </button>

                                </div>

                            <?php endforeach; ?>

                        </div>

                        <footer>
                            <button type="button" class="btn btn-primary" id="addressNew"
                                    data-new="<?= e(json_encode([
                                        'name' => $user['fullname'], 'phone' => $user['phone'] ?? ''
                                    ], JSON_UNESCAPED_UNICODE)) ?>">
                                <i class="fa-solid fa-plus"></i>
                                Thêm địa chỉ mới
                            </button>
                        </footer>

                    </div>

                    <!-- FORM THEM HOAC SUA -->

                    <div class="address-view" id="addressEdit" hidden>

                        <header>
                            <h2>
                                <span data-title="new">Địa chỉ mới</span>
                                <span data-title="edit" hidden>Chỉnh sửa địa chỉ</span>
                            </h2>
                        </header>

                        <div class="address-body">
                            <?php addressFields($addressDraft ?? [
                                'receiver_name' => $user['fullname'],
                                'phone' => $user['phone'] ?? ''
                            ], !$addresses); ?>
                        </div>

                        <footer>
                            <button type="button" class="address-back" id="addressBack">Trở lại</button>
                            <button type="submit" name="action" value="save_address"
                                    formnovalidate class="btn btn-primary" id="addressSave">Hoàn thành</button>
                        </footer>

                    </div>

                </dialog>

            </section>

            <!-- ========================================
                 2. SAN PHAM, GOM THEO CUA HANG
            ======================================== -->

            <section class="co-card co-products">

                <div class="co-row co-head">
                    <h2>Sản phẩm</h2>
                    <span>Đơn giá</span>
                    <span>Số lượng</span>
                    <span>Thành tiền</span>
                </div>

                <?php foreach ($groups as $group): ?>

                    <h3>
                        <i class="fa-solid fa-store"></i>
                        <span translate="no"><?= e($group['name']) ?></span>
                    </h3>

                    <?php foreach ($group['items'] as $item): ?>

                        <div class="co-row co-item">

                            <div class="co-name">

                                <?php if ($image = productImage($item['image'])): ?>
                                    <img src="<?= e($image) ?>" alt="">
                                <?php endif; ?>

                                <div>
                                    <strong><?= e($item['title']) ?></strong>
                                    <?php if ($item['variant_name'] !== null): ?>
                                        <small><span>Phân loại:</span>
                                            <span><?= e($item['variant_name']) ?></span></small>
                                    <?php endif; ?>
                                </div>

                            </div>

                            <span class="co-price">
                                <?= money($item['price']) ?>
                                <?php if ($item['old_price'] > $item['price']): ?>
                                    <del><?= money($item['old_price']) ?></del>
                                <?php endif; ?>
                            </span>

                            <span class="co-quantity"><?= (int) $item['quantity'] ?></span>

                            <span class="co-line"><?= money($item['line_total']) ?></span>

                        </div>

                    <?php endforeach; ?>

                <?php endforeach; ?>

                <!-- LOI NHAN VA VAN CHUYEN -->

                <div class="co-delivery">

                    <div class="co-note">
                        <label for="orderNote">Lời nhắn</label>
                        <input name="note" id="orderNote" value="<?= e($note) ?>"
                               maxlength="500" placeholder="Lưu ý cho người bán">
                    </div>

                    <details class="co-shipping">

                        <summary>
                            <span>Phương thức vận chuyển</span>
                            <strong>
                                <i class="fa-solid <?= $shipMethod === 'express' ? 'fa-bolt' : 'fa-truck' ?>"></i>
                                <?= e(shippingOptions()[$shipMethod][0]) ?>
                            </strong>
                            <span class="co-change">Thay đổi</span>
                            <b><?= money($quote['shipping']) ?></b>
                        </summary>

                        <?php foreach (shippingOptions() as $key => [$label, $fee]): ?>

                            <label>
                                <input type="radio" name="shipping_method"
                                       value="<?= e($key) ?>"
                                       <?= $shipMethod === $key ? 'checked' : '' ?>>
                                <span><?= e($label) ?></span>
                                <b><?= money(shippingFee($quote['subtotal'], $key)) ?></b>
                            </label>

                        <?php endforeach; ?>

                    </details>

                </div>

                <p class="co-subtotal">
                    <span>Tổng số tiền (<?= $itemCount ?> sản phẩm):</span>
                    <strong><?= money($quote['subtotal'] + $quote['shipping']) ?></strong>
                </p>

            </section>

            <!-- ========================================
                 3. VOUCHER
            ======================================== -->

            <section class="co-card co-voucher">

                <h2>
                    <i class="fa-solid fa-ticket"></i>
                    Voucher
                </h2>

                <?php if ($quote['voucher_code']): ?>
                    <p>
                        <code><?= e($quote['voucher_code']) ?></code>
                        <span>−<?= money($quote['discount']) ?></span>
                    </p>
                <?php endif; ?>

                <button type="button" class="co-change" id="voucherOpen">
                    <?= $quote['voucher_code'] ? 'Thay đổi' : 'Chọn voucher' ?>
                </button>

        <dialog class="voucher-dialog" id="voucherDialog" autofocus aria-labelledby="voucherTitle">

            <h2 id="voucherTitle">Chọn voucher</h2>

            <div class="voucher-code">
                <label for="voucherCode">Mã voucher</label>
                <input name="voucher_code" id="voucherCode"
                       value="<?= e($code) ?>" maxlength="50"
                       autocomplete="off" placeholder="Nhập mã giảm giá">
                <button type="submit" name="action" value="preview"
                        formnovalidate class="btn btn-outline">Áp dụng</button>
            </div>

            <?php $choices = voucherChoices($userId, $quote['items']); ?>

            <div class="voucher-list">

                <?php if ($choices): ?>
                    <p>Có thể chọn 1 voucher</p>
                <?php else: ?>
                    <p>Hiện chưa có voucher nào cho đơn hàng này.</p>
                <?php endif; ?>

                <?php foreach ($choices as $v): ?>

                    <?php $usable = $v['reason'] === ''; ?>

                    <label class="voucher-item <?= $usable ? '' : 'is-off' ?>">

                        <span class="voucher-side">
                            <i class="fa-solid <?= $v['seller_id'] === null ? 'fa-ticket' : 'fa-store' ?>"></i>
                            <small><?= e($v['seller_id'] === null
                                ? 'Toàn sàn' : ($v['shop_name'] ?? 'Cửa hàng')) ?></small>
                        </span>

                        <span class="voucher-main">
                            <strong><?= e(voucherText($v)) ?></strong>
                            <span><?= e(voucherRule($v)) ?></span>
                            <small>
                                <code><?= e($v['code']) ?></code>
                                <span>HSD: <?= date('d/m/Y', strtotime($v['end_date'])) ?></span>
                                <span>Còn <?= $v['usage_limit'] - $v['used_count'] ?> lượt</span>
                                <?php if ($v['saved']): ?><b>Đã lưu</b><?php endif; ?>
                            </small>
                        </span>

                        <input type="radio" name="voucher_pick"
                               value="<?= e($v['code']) ?>"
                               aria-label="<?= e($v['code']) ?>"
                               <?= $usable ? '' : 'disabled' ?>
                               <?= $usable && $quote['voucher_code'] === $v['code'] ? 'checked' : '' ?>>

                        <span class="voucher-reason">
                            <?= $usable
                                ? 'Giảm ' . money($v['discount']) . ' cho đơn này'
                                : e($v['reason']) ?>
                        </span>

                    </label>

                <?php endforeach; ?>

            </div>

            <div class="voucher-buttons">

                <?php if ($quote['voucher_code']): ?>
                    <button type="button" class="voucher-none" id="voucherNone">Không dùng voucher</button>
                <?php endif; ?>

                <button type="button" class="btn btn-outline" id="voucherBack">Trở lại</button>

                <button type="submit" name="action" value="preview"
                        formnovalidate class="btn btn-primary" id="voucherOk">Đồng ý</button>

            </div>

        </dialog>

            </section>

            <!-- ========================================
                 4. THANH TOAN VA TONG TIEN
            ======================================== -->

            <section class="co-card co-pay">

                <div class="co-methods" role="radiogroup" aria-labelledby="payTitle">

                    <h2 id="payTitle">Phương thức thanh toán</h2>

                    <div>
                        <?php foreach ($payMethods as $method): ?>
                            <label>
                                <input type="radio" name="payment_method"
                                       value="<?= e($method) ?>"
                                       <?= $method === 'wallet' && !$walletOk ? 'disabled' : '' ?>
                                       <?= $paymentMethod === $method ? 'checked' : '' ?>>
                                <span><?= e($payLabels[$method][0]) ?>
                                    <?php if ($method === 'wallet'): ?>
                                        <em><?= money($balance) ?></em>
                                    <?php endif; ?></span>
                                <small><?= e($payLabels[$method][1]) ?></small>
                            </label>
                        <?php endforeach; ?>
                    </div>

                </div>

                <dl class="co-totals">

                    <div>
                        <dt>Tổng tiền hàng</dt>
                        <dd><?= money($quote['subtotal']) ?></dd>
                    </div>

                    <div>
                        <dt>Phí vận chuyển</dt>
                        <dd><?= money($quote['shipping']) ?></dd>
                    </div>

                    <?php if ($quote['discount'] > 0): ?>
                        <div>
                            <dt>Voucher giảm giá</dt>
                            <dd class="co-minus">−<?= money($quote['discount']) ?></dd>
                        </div>
                    <?php endif; ?>

                    <div class="co-total">
                        <dt>Tổng thanh toán</dt>
                        <dd><?= money($quote['total']) ?></dd>
                    </div>

                </dl>

                <div class="co-submit">

                    <p>
                        <span>Nhấn “Đặt hàng” nghĩa là bạn đồng ý với</span>
                        <a href="<?= url('frontend/shopping/chinhsach.php') ?>">Chính sách bán hàng</a>
                    </p>

                    <button type="submit" name="action" value="place_order"
                            class="btn btn-primary"
                            <?= $signature === '' ? 'disabled' : '' ?>>Đặt hàng</button>

                </div>

            </section>

        </form>

    <?php endif; ?>

</main>

<?php if ($quote) { addressScript(); } ?>

<script>
(function () {

    // ----- Dia chi nhan hang -----

    const form = document.getElementById('checkoutForm');

    if (!form) return;

    const book = document.getElementById('addressDialog');
    const listView = document.getElementById('addressList');
    const editView = document.getElementById('addressEdit');
    const saveButton = document.getElementById('addressSave');
    const picks = book.querySelectorAll('[name="address_pick"]');
    const newButton = document.getElementById('addressNew');

    function showList() {
        listView.hidden = false;
        editView.hidden = true;
    }

    function showForm(data) {

        const editing = Number(data.id) > 0;

        book.querySelector('[data-title="new"]').hidden = editing;
        book.querySelector('[data-title="edit"]').hidden = !editing;

        listView.hidden = true;
        editView.hidden = false;
    }

    function openNew() {
        const data = JSON.parse(newButton.dataset.new);
        showForm(data);
        window.addressForm.fill(data, picks.length === 0);
    }

    // Chua co dia chi nao thi vao thang form
    function openBook() {
        if (picks.length) {
            showList();
        } else {
            openNew();
        }
        book.showModal();
    }

    document.getElementById('addressOpen').addEventListener('click', openBook);
    newButton.addEventListener('click', openNew);

    document.getElementById('addressClose').addEventListener('click', function () {
        book.close();
    });

    document.getElementById('addressBack').addEventListener('click', function () {
        if (picks.length) {
            showList();
        } else {
            book.close();
        }
    });

    book.querySelectorAll('[data-edit]').forEach(function (button) {
        button.addEventListener('click', function () {
            const data = JSON.parse(button.dataset.edit);
            showForm(data);
            window.addressForm.fill(data, false);
        });
    });

    // Chon mot dia chi: dung ngay cho don nay
    picks.forEach(function (radio) {

        function use() {

            form.receiver_name.value = radio.dataset.name;
            form.receiver_phone.value = radio.dataset.phone;
            form.receiver_address.value = radio.dataset.address;

            document.getElementById('showName').textContent =
                radio.dataset.name + ' ' + radio.dataset.phone;
            document.getElementById('showAddress').textContent = radio.dataset.address;
            document.getElementById('showDefault').hidden = radio.dataset.default !== '1';

            book.close();
        }

        radio.addEventListener('change', use);

        // Bam lai dia chi dang chon cung dong bang
        radio.addEventListener('click', function () {
            if (book.open) use();
        });
    });

    saveButton.addEventListener('click', function (event) {
        if (!window.addressForm.valid()) event.preventDefault();
    });

    // Enter trong form dia chi la luu dia chi, khong phai dat hang
    editView.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && event.target.matches('input')) {
            event.preventDefault();
            saveButton.click();
        }
    });

    // Chua co dia chi ma bam Dat hang thi mo form
    form.addEventListener('submit', function (event) {
        if (event.submitter && event.submitter.value === 'place_order' &&
            !form.receiver_address.value) {
            event.preventDefault();
            openBook();
        }
    });

    <?php if (!empty($openAddress)): ?>
        <?php if ($addressDraft): ?>
            showForm({ id: <?= (int) $addressDraft['id'] ?> });
            book.showModal();
            window.addressForm.showMap();
            window.addressForm.showError(<?= json_encode($addressError, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>);
        <?php else: ?>
            openBook();
        <?php endif; ?>
    <?php endif; ?>

    // Bang chon voucher
    const dialog = document.getElementById('voucherDialog');

    if (dialog) {

        const code = document.getElementById('voucherCode');
        const none = document.getElementById('voucherNone');

        document.getElementById('voucherOpen').addEventListener('click', function () {
            dialog.showModal();
        });

        document.getElementById('voucherBack').addEventListener('click', function () {
            dialog.close();
        });

        // Dong ma khong dong y: tra lai lua chon cu
        dialog.addEventListener('close', function () {
            code.value = code.defaultValue;
            dialog.querySelectorAll('[name="voucher_pick"]').forEach(function (radio) {
                radio.checked = radio.defaultChecked;
            });
        });

        dialog.addEventListener('change', function (event) {
            if (event.target.name === 'voucher_pick') {
                code.value = event.target.value;
            }
        });

        if (none) {
            none.addEventListener('click', function () {
                code.value = '';
                code.form.requestSubmit(document.getElementById('voucherOk'));
            });
        }
    }

    // Doi cach giao hang thi tinh lai tong tien o may chu
    document.querySelectorAll('[name="shipping_method"]')
        .forEach(function (radio) {
            radio.addEventListener('change', function () {
                radio.form.requestSubmit(
                    radio.form.querySelector('[value="preview"]')
                );
            });
        });

})();
</script>

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>