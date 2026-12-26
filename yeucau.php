<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// Khach hang gui va theo doi yeu cau huy, doi tra, ho tro thanh toan
$user = requireRole('customer');
$userId = (int) $user['id'];

handlePost(function ($action) use ($userId) {

    if ($action !== 'create') {
        return null;
    }

    $type = postText('type');
    $reason = postText('reason');
    $sellerId = postInt('seller_id');

    if (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) {
        throw new DomainException('Lý do phải từ 10 đến 1000 ký tự.');
    }

    // Kiem tra quyen so huu: don phai thuoc tai khoan nay
    $order = dbRow(
        "SELECT * FROM orders WHERE id = ? AND user_id = ? FOR UPDATE",
        [postInt('order_id'), $userId]
    );

    if (!$order) {
        throw new DomainException('Không tìm thấy đơn hàng của bạn.');
    }

    $orderId = (int) $order['id'];

    $parts = dbAll(
        "SELECT seller_id, status, updated_at FROM order_fulfilments
         WHERE order_id = ?",
        [$orderId]
    );

    if ($sellerId > 0 && !in_array(
        $sellerId,
        array_map('intval', array_column($parts, 'seller_id')),
        true
    )) {
        throw new DomainException('Cửa hàng không thuộc đơn hàng này.');
    }

    if ($type === 'cancel') {

        $sellerId = 0;

        $sent = array_intersect(
            array_column($parts, 'status'),
            ['shipping', 'completed']
        );

        if (!in_array($order['status'], ['pending', 'confirmed'], true) || $sent) {
            throw new DomainException('Đơn đã giao đi, không thể yêu cầu hủy.');
        }

        if ($order['payment_method'] === 'online' &&
            $order['payment_status'] !== 'paid') {
            throw new DomainException(
                'Đơn chưa thanh toán: hãy hủy ngay tại trang thanh toán.'
            );
        }

    } elseif ($type === 'return') {

        $days = (int) setting('return_days', '7');

        // Cua hang da giao den noi (khach chua can bam nhan) la duoc doi tra
        $inTime = dbVal(
            "SELECT MIN(status = 'completed') = 1
                AND MAX(updated_at) >= NOW() - INTERVAL ? DAY
             FROM order_fulfilments
             WHERE order_id = ? AND (? = 0 OR seller_id = ?)",
            [$days, $orderId, $sellerId, $sellerId]
        );

        if ($order['status'] === 'cancelled' || !$inTime) {
            throw new DomainException(
                'Chỉ đổi trả hàng đã giao trong vòng ' . $days . ' ngày.'
            );
        }

    } elseif ($type === 'payment') {

        $sellerId = 0;

        if ($order['payment_method'] !== 'online') {
            throw new DomainException('Đơn này không thanh toán trực tuyến.');
        }

    } else {

        return null;
    }

    $open = dbVal(
        "SELECT COUNT(*) FROM support_requests
         WHERE order_id = ? AND (
            (type = ? AND status = 'pending')
            OR (? <> 'payment' AND status IN ('approved', 'refunded')
                AND (seller_id = 0 OR ? = 0 OR seller_id = ?)))",
        [$orderId, $type, $type, $sellerId, $sellerId]
    );

    if ((int) $open > 0) {
        throw new DomainException('Đơn này đã có yêu cầu đang hoặc đã xử lý.');
    }

    dbRun(
        "INSERT INTO support_requests
            (order_id, user_id, seller_id, type, reason, refund_amount)
         VALUES (?, ?, ?, ?, ?, ?)",
        [
            $orderId, $userId, $sellerId, $type, $reason,
            $type === 'payment' ? 0 : refundAmount($order, $sellerId)
        ]
    );

    return 'Đã gửi yêu cầu. Chúng tôi sẽ phản hồi tại trang này.';

}, 'frontend/shopping/yeucau.php');

// Don hang duoc chon san
$order = null;

if (getInt('order') > 0) {

    $order = dbRow(
        "SELECT * FROM orders WHERE id = ? AND user_id = ?",
        [getInt('order'), $userId]
    );

    if (!$order) {
        abortPage(404, 'Không tìm thấy đơn hàng.');
    }
}

[$requests, $hasNext] = paginate(
    "SELECT r.*, o.order_code, COALESCE(s.name, 'Toàn bộ đơn') AS shop_name
     FROM support_requests r
     JOIN orders o ON o.id = r.order_id
     LEFT JOIN shops s ON s.seller_id = r.seller_id
     WHERE r.user_id = ? ORDER BY r.id DESC",
    [$userId]
);

pageStart(
    'Yêu cầu hỗ trợ',
    'Hủy đơn, đổi trả hoàn tiền và hỗ trợ thanh toán.'
);
?>

<?php if ($order): ?>

    <section class="manage-panel">

        <h2>Gửi yêu cầu cho đơn <?= e($order['order_code']) ?></h2>

        <form method="POST">

            <?= csrfField() ?>

            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">

            <div class="manage-form-grid">

                <div class="form-group">
                    <label for="type">Bạn cần gì?</label>
                    <select name="type" id="type">
                        <?php foreach (['cancel', 'return', 'payment'] as $t): ?>
                            <option value="<?= $t ?>"
                                <?= getStr('type') === $t ||
                                    ($order['status'] === 'completed' && $t === 'return'
                                        && getStr('type') === '')
                                    ? 'selected' : '' ?>>
                                <?= e(requestTypeText($t)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="seller">Áp dụng cho</label>
                    <select name="seller_id" id="seller">
                        <option value="0">Toàn bộ đơn</option>
                        <?php foreach (dbAll(
                            "SELECT f.seller_id, s.name FROM order_fulfilments f
                             JOIN shops s ON s.seller_id = f.seller_id
                             WHERE f.order_id = ?",
                            [(int) $order['id']]
                        ) as $s): ?>
                            <option value="<?= (int) $s['seller_id'] ?>"
                                <?= getInt('seller') === (int) $s['seller_id']
                                    ? 'selected' : '' ?>>
                                Hàng của <?= e($s['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small>Chọn cửa hàng chỉ dùng cho yêu cầu đổi trả.</small>
                </div>

                <div class="form-group full-width">
                    <label for="reason">Lý do</label>
                    <textarea name="reason" id="reason" rows="4"
                              minlength="10" maxlength="1000" required></textarea>
                </div>

            </div>

            <button class="btn btn-primary" name="action" value="create">
                Gửi yêu cầu
            </button>

        </form>

    </section>

<?php else: ?>

    <div class="detail-note">
        Để gửi yêu cầu mới, mở một đơn trong
        <a href="<?= url('frontend/shopping/donhang.php') ?>"><strong>Đơn hàng của tôi</strong></a>
        rồi chọn “Hủy, đổi trả hoặc cần hỗ trợ”.
    </div>

<?php endif; ?>

<section class="manage-panel">

    <h2>Yêu cầu đã gửi</h2>

    <div class="table-wrap">
        <table class="manage-table">
            <thead>
                <tr><th>Đơn hàng</th><th>Yêu cầu</th><th>Lý do</th>
                    <th>Số tiền hoàn</th><th>Trạng thái</th></tr>
            </thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td><a href="<?= url('frontend/shopping/donhang.php?id=' . $r['order_id']) ?>">
                        <strong><?= e($r['order_code']) ?></strong></a>
                        <br><small><?= e($r['created_at']) ?></small></td>
                    <td><?= e(requestTypeText($r['type'])) ?>
                        <br><small><?= e($r['shop_name']) ?></small></td>
                    <td><?= e($r['reason']) ?>
                        <?php foreach (['seller_note' => 'Người bán', 'admin_note' => 'Quản trị viên'] as $k => $who): ?>
                            <?php if ($r[$k]): ?>
                                <br><small><?= $who ?>: <?= e($r[$k]) ?></small>
                            <?php endif; ?>
                        <?php endforeach; ?></td>
                    <td><?= $r['refund_amount'] > 0 ? money($r['refund_amount']) : 'Không' ?></td>
                    <td><?= tag(requestStatusText($r['status']), $r['status'] !== 'rejected') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$requests): ?>
                <tr><td colspan="5">Bạn chưa gửi yêu cầu nào.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?= pager($hasNext) ?>

</section>

<?php pageEnd(); ?>
