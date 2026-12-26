<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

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

// Dia chi da luu va phuong thuc duoc Admin bat
$addresses = dbAll(
    "SELECT * FROM addresses WHERE user_id = ?
     ORDER BY is_default DESC, id DESC",
    [$userId]
);

if ($addresses) {
    $name = $addresses[0]['receiver_name'];
    $phone = $addresses[0]['phone'];
    $address = $addresses[0]['address'];
}

$payMethods = array_keys(array_filter([
    'cod' => setting('pay_cod', '1') === '1',
    'online' => setting('pay_online', '1') === '1'
]));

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
    // 2. XAC NHAN DAT HANG COD
    // ==============================

    if ($action === 'place_order') {

        $inTransaction = false;

        try {

            if (mb_strlen($name) < 2 ||
                mb_strlen($name) > 150) {

                throw new DomainException(
                    'Họ tên người nhận không hợp lệ.'
                );
            }

            if (!preg_match('/^\+?[0-9]{9,15}$/', $phone)) {

                throw new DomainException(
                    'Số điện thoại không hợp lệ.'
                );
            }

            if (mb_strlen($address) < 5 ||
                mb_strlen($address) > 255) {

                throw new DomainException(
                    'Vui lòng nhập địa chỉ nhận hàng hợp lệ.'
                );
            }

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
                 AND role = 'customer'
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

            // Tao ma don hang duy nhat
            $orderCode = 'DH'
                . date('ymd')
                . strtoupper(bin2hex(random_bytes(8)));

            $subtotal = $quote['subtotal'];
            $shipping = $quote['shipping'];
            $discount = $quote['discount'];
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
                $paymentMethod,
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

            // Xoa gio hang sau khi tao don
            $stmt = $conn->prepare(
                "DELETE FROM cart_items
                 WHERE user_id = ?"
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

require __DIR__ . '/../giao_dien_chung/header.php';
?>

<main class="container shopping-page">

    <div class="breadcrumb">
        <a href="<?= url() ?>">Trang chủ</a>
        / <a href="<?= url('frontend/shopping/giohang.php') ?>">Giỏ hàng</a>
        / Đặt hàng
    </div>

    <div class="checkout-steps">

        <div class="checkout-step active">
            <span>✓</span> Giỏ hàng
        </div>

        <div class="checkout-step active">
            <span>02</span> Đặt hàng
        </div>

        <div class="checkout-step">
            <span>03</span> Hoàn tất
        </div>

    </div>

    <div class="section-heading">
        <div>
            <span class="eyebrow">CHECKOUT</span>
            <h2>Thông tin đặt hàng</h2>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-error">
            <?= e($error) ?>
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

        <form method="POST" class="cart-layout">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrfToken()) ?>">

            <input type="hidden"
                   name="quote_signature"
                   value="<?= e($signature) ?>">

            <div>

                <section class="checkout-panel">

                    <h2>
                        <i class="fa-solid fa-location-dot"></i>
                        Thông tin nhận hàng
                    </h2>

                    <?php if ($addresses): ?>

                        <div class="form-group">

                            <label for="savedAddress">Địa chỉ đã lưu</label>

                            <select id="savedAddress">

                                <?php foreach ($addresses as $a): ?>

                                    <option data-name="<?= e($a['receiver_name']) ?>"
                                            data-phone="<?= e($a['phone']) ?>"
                                            data-address="<?= e($a['address']) ?>">
                                        <?= e($a['receiver_name'] . ' – ' . $a['address']) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    <?php endif; ?>

                    <div class="form-group">
                        <label>Họ và tên người nhận</label>
                        <input name="receiver_name"
                               value="<?= e($name) ?>"
                               maxlength="150" required>
                    </div>

                    <div class="form-group">
                        <label>Số điện thoại</label>
                        <input type="tel"
                               name="receiver_phone"
                               value="<?= e($phone) ?>"
                               maxlength="20" required>
                    </div>

                    <div class="form-group">
                        <label>Địa chỉ giao hàng</label>
                        <textarea name="receiver_address"
                                  rows="3"
                                  maxlength="255"
                                  required><?= e($address) ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>Ghi chú</label>
                        <textarea name="note"
                                  rows="3"
                                  maxlength="500"
                                  placeholder="Ghi chú cho đơn hàng..."><?= e($note) ?></textarea>
                    </div>

                </section>

                <section class="checkout-panel">

                    <h2>
                        <i class="fa-solid fa-truck"></i>
                        Phương thức vận chuyển
                    </h2>

                    <?php foreach (shippingOptions() as $key => [$label, $fee]): ?>

                        <label class="payment-option">

                            <input type="radio"
                                   name="shipping_method"
                                   value="<?= e($key) ?>"
                                   <?= $shipMethod === $key ? 'checked' : '' ?>>

                            <i class="fa-solid <?= $key === 'express'
                                ? 'fa-bolt' : 'fa-truck' ?>"></i>

                            <div>
                                <strong><?= e($label) ?></strong>
                                <small>
                                    <?= money(shippingFee(
                                        $quote['subtotal'], $key
                                    )) ?>
                                </small>
                            </div>

                        </label>

                    <?php endforeach; ?>

                </section>

                <section class="checkout-panel">

                    <h2>
                        <i class="fa-solid fa-wallet"></i>
                        Phương thức thanh toán
                    </h2>

                    <?php if (in_array('cod', $payMethods, true)): ?>

                    <label class="payment-option">

                        <input type="radio"
                               name="payment_method"
                               value="cod"
                               <?= $paymentMethod === 'cod'
                                   ? 'checked' : '' ?>>

                        <i class="fa-solid fa-money-bill-wave"></i>

                        <div>
                            <strong>Thanh toán khi nhận hàng</strong>
                            <small>Thanh toán COD.</small>
                        </div>

                    </label>

                    <?php endif; ?>

                    <?php if (in_array('online', $payMethods, true)): ?>

                    <label class="payment-option">

                        <input type="radio"
                               name="payment_method"
                               value="online"
                               <?= $paymentMethod === 'online'
                                   ? 'checked' : '' ?>>

                        <i class="fa-solid fa-qrcode"></i>

                        <div>
                            <strong>Thanh toán QR Demo</strong>
                            <small>
                                Mô phỏng quy trình PayOS.
                                Không chuyển tiền thật.
                            </small>
                        </div>

                    </label>

                    <?php endif; ?>

                </section>

            </div>

            <aside class="order-summary">

                <h2>Tóm tắt đơn hàng</h2>

                <?php foreach ($quote['items'] as $item): ?>

                    <div class="checkout-product">

                        <?php $image = productImage($item['image']); ?>

                        <?php if ($image): ?>
                            <img src="<?= e($image) ?>"
                                 alt="<?= e($item['name']) ?>">
                        <?php endif; ?>

                        <div>
                            <strong><?= e($item['name']) ?></strong>
                            <small>
                                SL: <?= (int) $item['quantity'] ?>
                            </small>
                        </div>

                        <span><?= money($item['line_total']) ?></span>

                    </div>

                <?php endforeach; ?>

                <div class="voucher-input">

                    <input name="voucher_code"
                           value="<?= e($code) ?>"
                           maxlength="50"
                           list="savedVouchers"
                           aria-label="Mã giảm giá"
                           placeholder="Nhập mã giảm giá">

                    <button type="submit"
                            name="action"
                            value="preview"
                            formnovalidate
                            class="btn btn-outline">
                        Áp dụng
                    </button>

                </div>

                <datalist id="savedVouchers">
                    <?php foreach (dbAll(
                        "SELECT v.code FROM voucher_saves vs
                         JOIN vouchers v ON v.id = vs.voucher_id
                         WHERE vs.user_id = ? AND v.status = 1
                         AND CURDATE() BETWEEN v.start_date AND v.end_date
                         AND v.used_count < v.usage_limit",
                        [$userId]
                    ) as $v): ?>
                        <option value="<?= e($v['code']) ?>"></option>
                    <?php endforeach; ?>
                </datalist>

                <a class="voucher-link" href="<?= url('frontend/shopping/voucher.php') ?>">
                    Xem voucher của tôi
                </a>

                <?php if ($quote['voucher_code']): ?>

                    <div class="alert alert-success">
                        Đã áp dụng <?= e($quote['voucher_code']) ?>
                    </div>

                <?php endif; ?>

                <div class="summary-row">
                    <span>Tạm tính</span>
                    <strong><?= money($quote['subtotal']) ?></strong>
                </div>

                <div class="summary-row">
                    <span>Phí vận chuyển</span>
                    <strong><?= money($quote['shipping']) ?></strong>
                </div>

                <div class="summary-row">
                    <span>Giảm giá</span>
                    <strong>−<?= money($quote['discount']) ?></strong>
                </div>

                <div class="summary-total">
                    <span>Tổng thanh toán</span>
                    <strong><?= money($quote['total']) ?></strong>
                </div>

                <button type="submit"
                        name="action"
                        value="place_order"
                        class="btn btn-primary checkout-button"
                        <?= $signature === '' ? 'disabled' : '' ?>>

                    Xác nhận đặt hàng

                    <i class="fa-solid fa-arrow-right"></i>

                </button>

                <p class="summary-note">
                    Vui lòng kiểm tra thông tin nhận hàng
                    trước khi xác nhận.
                </p>

            </aside>

        </form>

    <?php endif; ?>

</main>

<script>
(function () {

    const saved = document.getElementById('savedAddress');

    if (saved) {
        saved.addEventListener('change', function () {

            const data = saved.selectedOptions[0].dataset;
            const form = saved.form;

            form.receiver_name.value = data.name;
            form.receiver_phone.value = data.phone;
            form.receiver_address.value = data.address;
        });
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
