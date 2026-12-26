<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// Xu ly huy don, doi tra, hoan tien va ho tro thanh toan
$admin = requireRole('admin');
$adminId = (int) $admin['id'];
$refundId = 0;

handlePost(function ($action) use ($adminId, &$refundId) {

    $request = dbRow(
        "SELECT * FROM support_requests WHERE id = ? FOR UPDATE", [postInt('request_id')]
    );

    if (!$request) {
        throw new DomainException('Yêu cầu không tồn tại.');
    }

    $id = (int) $request['id'];
    $note = mb_substr(postText('admin_note'), 0, 500);
    $order = dbRow("SELECT * FROM orders WHERE id = ? FOR UPDATE", [(int) $request['order_id']]);

    // ---- Gui lai lenh hoan tien toi cong thanh toan ----

    if ($action === 'refund' && $request['status'] === 'approved' &&
        $order['payment_method'] === 'online') {

        $refundId = $id;

        return 'Đã gửi lệnh hoàn tiền tới cổng thanh toán.';
    }

    // ---- Don COD: ghi nhan chung tu chuyen khoan ----

    if ($action === 'manual_refund' && $request['status'] === 'approved' &&
        $order['payment_method'] === 'cod') {

        $reference = postText('refund_ref');

        if (!preg_match('/^[A-Za-z0-9_-]{4,100}$/', $reference)) {
            throw new DomainException('Nhập mã giao dịch chuyển khoản (chữ, số, gạch ngang).');
        }

        dbRun(
            "UPDATE support_requests SET status = 'refunded', refund_ref = ?,
                refunded_at = NOW(), handled_by = ? WHERE id = ?",
            [$reference, $adminId, $id]
        );

        audit('refund_manual', 'request#' . $id,
            $order['order_code'] . ' ' . money($request['refund_amount']) . ' ' . $reference);

        return 'Đã ghi nhận hoàn tiền.';
    }

    if ($request['status'] !== 'pending' || !in_array($action, ['approve', 'reject'], true)) {
        throw new DomainException('Yêu cầu đã được xử lý.');
    }

    if ($note === '') {
        throw new DomainException('Vui lòng nhập phản hồi cho khách hàng.');
    }

    $status = 'rejected';

    if ($action === 'approve') {

        $paid = $order['payment_status'] === 'paid';

        if ($request['type'] === 'payment') {

            $status = 'resolved';

        } elseif ($request['type'] === 'cancel') {

            $sent = dbVal(
                "SELECT COUNT(*) FROM order_fulfilments WHERE order_id = ?
                 AND status IN ('shipping', 'completed')", [(int) $order['id']]
            );

            if (!in_array($order['status'], ['pending', 'confirmed'], true) || (int) $sent > 0 ||
                ($order['payment_method'] === 'online' && !$paid)) {
                throw new DomainException('Đơn không còn đủ điều kiện hủy.');
            }

            restoreOrder($order, 'Hoàn kho đơn');
            dbRun("UPDATE orders SET status = 'cancelled' WHERE id = ?", [(int) $order['id']]);

            $status = $paid ? 'approved' : 'resolved';

        } else {

            if (!$paid) {
                throw new DomainException(
                    'Đơn chưa ghi nhận thu tiền. Hãy xác nhận đã thu tiền COD trong đơn trước.'
                );
            }

            $moving = dbVal(
                "SELECT COUNT(*) FROM order_fulfilments
                 WHERE order_id = ? AND (? = 0 OR seller_id = ?)
                 AND status <> 'completed'",
                [(int) $order['id'], (int) $request['seller_id'], (int) $request['seller_id']]
            );

            if ($order['status'] === 'cancelled' || (int) $moving > 0) {
                throw new DomainException('Chỉ đổi trả hàng đã giao tới khách.');
            }

            // Khach da tra hang tuc la da nhan: dong phan don nay lai
            markReceived(
                $order['id'],
                (int) $request['seller_id'] ?: null
            );
            syncOrderStatus($order['id']);

            $status = 'approved';

            // Nhan lai hang con ban duoc thi nhap lai kho
            if (postText('restock') === '1') {
                foreach (dbAll(
                    "SELECT * FROM order_items WHERE order_id = ? AND (? = 0 OR seller_id = ?)",
                    [(int) $order['id'], (int) $request['seller_id'], (int) $request['seller_id']]
                ) as $item) {
                    changeStock($item['product_id'], $item['variant_id'],
                        (int) $item['quantity'], 'Khách trả hàng ' . $order['order_code']);
                }
            }
        }
    }

    dbRun(
        "UPDATE support_requests SET status = ?, admin_note = ?, handled_by = ? WHERE id = ?",
        [$status, $note, $adminId, $id]
    );

    audit('request_' . $action, 'request#' . $id,
        $order['order_code'] . ' ' . $request['type'] . ': ' . $note);

    if ($status === 'approved' && $order['payment_method'] === 'online') {

        $refundId = $id;

        return 'Đã duyệt và gửi lệnh hoàn tiền tới cổng thanh toán.';
    }

    return $status === 'approved'
        ? 'Đã duyệt. Hãy chuyển khoản cho khách rồi nhập mã giao dịch.'
        : 'Đã xử lý yêu cầu.';

}, function () use (&$refundId) {

    // Goi cong thanh toan sau khi da luu, trang thai chi doi khi webhook xac nhan
    if ($refundId > 0 && !($_SESSION['shop_message']['error'] ?? true)) {
        try {
            sendRefund($refundId);
            shopMessage('Cổng thanh toán đã xác nhận hoàn tiền.');
        } catch (Throwable $ex) {
            error_log($ex->getMessage());
            shopMessage('Đã duyệt nhưng cổng thanh toán chưa phản hồi. Bấm "Gửi lệnh hoàn tiền" để thử lại.', true);
        }
    }

    return 'frontend/admin/yeucau.php';
});

$statuses = ['pending', 'approved', 'refunded', 'resolved', 'rejected'];
$status = in_array(getStr('status'), $statuses, true) ? getStr('status') : '';

[$requests, $hasNext] = paginate(
    "SELECT r.*, o.order_code, o.payment_method, o.payment_status,
            o.status AS order_status, u.fullname,
            COALESCE(s.name, 'Toàn bộ đơn') AS shop_name
     FROM support_requests r JOIN orders o ON o.id = r.order_id
     JOIN users u ON u.id = r.user_id LEFT JOIN shops s ON s.seller_id = r.seller_id
     WHERE (? = '' OR r.status = ?) AND o.order_code LIKE ?
     ORDER BY FIELD(r.status, 'pending', 'approved') DESC, r.id DESC",
    [$status, $status, '%' . getStr('q') . '%']
);

pageStart('Yêu cầu hỗ trợ', 'Hủy đơn, đổi trả, hoàn tiền và lỗi thanh toán.');
?>

<form method="GET" class="order-filter">
    <input type="search" name="q" value="<?= e(getStr('q')) ?>" placeholder="Tìm mã đơn hàng" aria-label="Tìm mã đơn">
    <select name="status" aria-label="Trạng thái">
        <option value="">Tất cả trạng thái</option>
        <?php foreach ($statuses as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(requestStatusText($s)) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-primary">Tìm kiếm</button>
</form>

<?php if (!$requests): ?>
    <div class="shopping-empty"><h2>Không có yêu cầu nào</h2></div>
<?php endif; ?>

<?php foreach ($requests as $r): ?>

    <section class="manage-panel">

        <h2><?= e(requestTypeText($r['type'])) ?> – <?= e($r['order_code']) ?></h2>

        <p><?= tag(requestStatusText($r['status']), $r['status'] !== 'rejected') ?>
            <?= e($r['fullname']) ?>, <?= e($r['created_at']) ?>, <?= e($r['shop_name']) ?>.
            Đơn: <?= e(orderStatusText($r['order_status'])) ?>,
            <?= e(paymentStatusText($r['payment_status'])) ?>.
            <a href="<?= url('frontend/shopping/donhang.php?id=' . $r['order_id']) ?>"><strong>Xem đơn</strong></a></p>

        <p><?= nl2br(e($r['reason'])) ?></p>

        <?php if ($r['refund_amount'] > 0): ?>
            <p>Số tiền hoàn nếu đã thu: <strong><?= money($r['refund_amount']) ?></strong>
                <?= $r['refund_ref'] ? '(' . e($r['refund_ref']) . ')' : '' ?></p>
        <?php endif; ?>
        <?php if ($r['seller_note']): ?><p>Người bán: <?= e($r['seller_note']) ?></p><?php endif; ?>
        <?php if ($r['admin_note']): ?><p>Phản hồi: <?= e($r['admin_note']) ?></p><?php endif; ?>

        <?php if (in_array($r['status'], ['pending', 'approved'], true)): ?>

            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">

                <?php if ($r['status'] === 'pending'): ?>

                    <div class="form-group"><label for="n<?= (int) $r['id'] ?>">Phản hồi cho khách</label>
                        <input name="admin_note" id="n<?= (int) $r['id'] ?>" maxlength="500" required></div>
                    <?php if ($r['type'] === 'return'): ?>
                        <label class="confirm-money"><input type="checkbox" name="restock" value="1">
                            Đã nhận lại hàng còn bán được, nhập lại kho</label>
                    <?php endif; ?>
                    <p class="table-actions">
                        <button class="btn btn-primary" name="action" value="approve">Duyệt</button>
                        <button class="btn btn-danger-outline" name="action" value="reject">Từ chối</button>
                    </p>

                <?php elseif ($r['payment_method'] === 'online'): ?>

                    <button class="btn btn-primary" name="action" value="refund">Gửi lệnh hoàn tiền</button>

                <?php else: ?>

                    <div class="order-filter">
                        <input name="refund_ref" maxlength="100" required placeholder="Mã giao dịch chuyển khoản" aria-label="Mã giao dịch">
                        <button class="btn btn-primary" name="action" value="manual_refund">Đã hoàn tiền</button>
                    </div>

                <?php endif; ?>

            </form>

        <?php endif; ?>

    </section>

<?php endforeach; ?>

<?= pager($hasNext) ?>

<?php pageEnd(); ?>
