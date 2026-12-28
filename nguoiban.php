<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

$admin = requireRole('admin');
$adminId = (int) $admin['id'];

handlePost(function ($action) use ($adminId) {

    $id = postInt('user_id');
    $note = postText('note');

    if (mb_strlen($note) > 500) {
        throw new DomainException('Nội dung tối đa 500 ký tự.');
    }

    $target = dbRow(
        "SELECT * FROM users WHERE id = ? AND deleted_at IS NULL FOR UPDATE", [$id]
    );

    if (!$target) {
        throw new DomainException('Tài khoản không tồn tại.');
    }

    // ---- Duyet hoac tu choi yeu cau ----

    if ($action === 'approve' || $action === 'reject') {

        $request = dbRow(
            "SELECT * FROM seller_requests WHERE user_id = ? FOR UPDATE", [$id]
        );

        if (!$request || $request['status'] !== 'pending' || $target['role'] !== 'customer') {
            throw new DomainException('Yêu cầu đã được xử lý hoặc không tồn tại.');
        }

        if ($action === 'reject' && $note === '') {
            throw new DomainException('Vui lòng nhập lý do từ chối.');
        }

        if ($action === 'approve') {

            if (!(int) $target['status']) {
                throw new DomainException('Không thể duyệt tài khoản đang bị khóa.');
            }

            dbRun("UPDATE users SET role = 'seller' WHERE id = ?", [$id]);

            dbRun(
                "INSERT INTO shops (seller_id, name, description, phone, email, address)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE name = VALUES(name),
                    description = VALUES(description), status = 'active', violation_note = NULL",
                [$id, $request['shop_name'], $request['shop_description'],
                    $target['phone'], $target['email'], $target['address']]
            );
        }

        dbRun(
            "UPDATE seller_requests SET status = ?, admin_note = ?,
                reviewed_by = ?, reviewed_at = NOW() WHERE id = ?",
            [$action === 'approve' ? 'approved' : 'rejected', $note, $adminId, (int) $request['id']]
        );

        audit('seller_' . $action, 'user#' . $id, $request['shop_name'] . ' ' . $note);

        return $action === 'approve' ? 'Đã duyệt người bán.' : 'Đã từ chối yêu cầu.';
    }

    if ($target['role'] !== 'seller') {
        throw new DomainException('Tài khoản này không phải người bán.');
    }

    if ($action === 'suspend') {

        if ($note === '') {
            throw new DomainException('Vui lòng nhập nội dung vi phạm.');
        }

        shopOf($id);
        dbRun("UPDATE shops SET status = 'suspended', violation_note = ? WHERE seller_id = ?", [$note, $id]);
        audit('shop_suspend', 'user#' . $id, $note);

        return 'Đã đình chỉ cửa hàng. Sản phẩm không còn hiển thị.';
    }

    if ($action === 'restore') {

        dbRun("UPDATE shops SET status = 'active', violation_note = NULL WHERE seller_id = ?", [$id]);
        audit('shop_restore', 'user#' . $id);

        return 'Đã cho cửa hàng hoạt động lại.';
    }

    if ($action === 'lock' || $action === 'unlock') {

        dbRun("UPDATE users SET status = ? WHERE id = ?", [$action === 'lock' ? 0 : 1, $id]);
        audit('user_' . $action, 'user#' . $id, $target['email']);

        return $action === 'lock' ? 'Đã khóa tài khoản người bán.' : 'Đã mở khóa tài khoản.';
    }

    return null;

}, function () {
    return 'frontend/admin/nguoiban.php' . (postInt('detail') ? '?id=' . postInt('user_id') : '');
});

$requests = dbAll(
    "SELECT r.*, u.fullname, u.email, u.status AS account_status
     FROM seller_requests r JOIN users u ON u.id = r.user_id
     WHERE r.status = 'pending' AND u.deleted_at IS NULL ORDER BY r.id LIMIT 50"
);

$revenueSql = "SELECT COALESCE(SUM(oi.line_total), 0) FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    WHERE oi.seller_id = u.id AND o.status = 'completed'
    AND o.payment_status = 'paid' AND NOT " . refundedSql();

$select = "SELECT u.id, u.fullname, u.email, u.status AS account_status, u.created_at,
        COALESCE(s.name, u.fullname) AS shop_name, s.logo, s.description, s.phone, s.address,
        COALESCE(s.status, 'active') AS shop_status, s.violation_note,
        (SELECT COUNT(*) FROM products p WHERE p.seller_id = u.id) AS products,
        (SELECT COUNT(*) FROM order_fulfilments f WHERE f.seller_id = u.id) AS orders,
        ($revenueSql) AS revenue
    FROM users u LEFT JOIN shops s ON s.seller_id = u.id
    WHERE u.role = 'seller' AND u.deleted_at IS NULL";

$detail = null;

if (getInt('id') > 0) {

    $detail = dbRow($select . " AND u.id = ?", [getInt('id')]);

    if (!$detail) {
        abortPage(404, 'Không tìm thấy người bán.');
    }

    $orders = dbAll(
        "SELECT o.id, o.order_code, o.created_at, f.status, SUM(oi.line_total) AS amount
         FROM order_fulfilments f JOIN orders o ON o.id = f.order_id
         JOIN order_items oi ON oi.order_id = o.id AND oi.seller_id = f.seller_id
         WHERE f.seller_id = ?
         GROUP BY o.id, o.order_code, o.created_at, f.status
         ORDER BY o.id DESC LIMIT 20", [(int) $detail['id']]
    );
}

$keyword = '%' . getStr('q') . '%';

[$sellers, $hasNext] = paginate(
    $select . " AND (u.fullname LIKE ? OR u.email LIKE ? OR s.name LIKE ?) ORDER BY u.id DESC",
    [$keyword, $keyword, $keyword]
);

pageStart('Người bán', 'Duyệt đăng ký, theo dõi cửa hàng và xử lý vi phạm.');
?>

<section class="manage-panel" id="seller-requests">

    <h2>Yêu cầu đăng ký bán hàng (<?= count($requests) ?>)</h2>

    <?php if (!$requests): ?><p>Không có yêu cầu chờ duyệt.</p><?php endif; ?>

    <div class="seller-grid">

        <?php foreach ($requests as $r): ?>

            <article class="seller-card">

                <span class="seller-logo"><?= e(mb_strtoupper(mb_substr($r['shop_name'], 0, 1))) ?></span>

                <h3><?= e($r['shop_name']) ?></h3>

                <div class="seller-facts">
                    <p><i class="fa-solid fa-user"></i> <?= e($r['fullname']) ?></p>
                    <p><i class="fa-solid fa-envelope"></i> <?= e($r['email']) ?></p>
                    <p><i class="fa-solid fa-calendar"></i> <?= date('d/m/Y', strtotime($r['created_at'])) ?></p>
                </div>

                <p class="seller-about"><?= nl2br(e($r['shop_description'])) ?></p>

                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="user_id" value="<?= (int) $r['user_id'] ?>">
                    <input name="note" maxlength="500" placeholder="Phản hồi (bắt buộc khi từ chối)"
                           aria-label="Phản hồi cho <?= e($r['shop_name']) ?>">
                    <button class="btn btn-primary" name="action" value="approve"
                        <?= $r['account_status'] ? '' : 'disabled' ?>>Phê duyệt</button>
                    <button class="btn btn-danger-outline" name="action" value="reject">Từ chối</button>
                </form>

            </article>

        <?php endforeach; ?>

    </div>

</section>

<?php if ($detail): ?>

    <section class="manage-panel">

        <h2><?= e($detail['shop_name']) ?></h2>

        <p><?= tag($detail['shop_status'] === 'active' ? 'Đang hoạt động' : 'Đang đình chỉ', $detail['shop_status'] === 'active') ?>
            <?= tag($detail['account_status'] ? 'Tài khoản mở' : 'Tài khoản khóa', $detail['account_status']) ?></p>
        <p>Chủ cửa hàng: <?= e($detail['fullname']) ?> – <?= e($detail['email']) ?> – <?= e($detail['phone']) ?></p>
        <p>Địa chỉ: <?= e($detail['address'] ?: 'Chưa cập nhật') ?></p>
        <p><?= nl2br(e($detail['description'])) ?></p>

        <?php if ($detail['violation_note']): ?>
            <p class="alert alert-error">Vi phạm: <?= e($detail['violation_note']) ?></p>
        <?php endif; ?>

        <div class="manage-stats">
            <div><span>Sản phẩm</span><strong><?= (int) $detail['products'] ?></strong></div>
            <div><span>Đơn hàng</span><strong><?= (int) $detail['orders'] ?></strong></div>
            <div><span>Tiền hàng đã bán</span><strong><?= money($detail['revenue']) ?></strong></div>
        </div>

        <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="user_id" value="<?= (int) $detail['id'] ?>">
            <input type="hidden" name="detail" value="1">
            <?php if ($detail['shop_status'] === 'active'): ?>
                <div class="form-group"><label for="note">Nội dung vi phạm</label>
                    <input name="note" id="note" maxlength="500"></div>
                <button class="btn btn-danger-outline" name="action" value="suspend">Đình chỉ cửa hàng</button>
            <?php else: ?>
                <button class="btn btn-primary" name="action" value="restore">Cho hoạt động lại</button>
            <?php endif; ?>
            <button class="btn btn-outline" name="action" value="<?= $detail['account_status'] ? 'lock' : 'unlock' ?>">
                <?= $detail['account_status'] ? 'Khóa tài khoản' : 'Mở khóa tài khoản' ?></button>
            <a class="btn btn-outline" href="<?= url('frontend/products/quanlysanpham.php?seller=' . $detail['id']) ?>">Xem sản phẩm</a>
        </form>

        <h2 class="panel-gap">Đơn hàng gần đây</h2>
        <div class="table-wrap"><table class="manage-table">
            <thead><tr><th>Mã đơn</th><th>Ngày đặt</th><th>Tiền hàng</th><th>Trạng thái</th></tr></thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr><td><a href="<?= url('frontend/shopping/donhang.php?id=' . $o['id']) ?>"><strong><?= e($o['order_code']) ?></strong></a></td>
                    <td><?= e($o['created_at']) ?></td><td><?= money($o['amount']) ?></td>
                    <td><?= e(orderStatusText($o['status'])) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$orders): ?><tr><td colspan="4">Chưa có đơn hàng.</td></tr><?php endif; ?>
            </tbody>
        </table></div>

    </section>

<?php endif; ?>

<section class="manage-panel">

    <h2>Danh sách người bán</h2>

    <form method="GET" class="order-filter">
        <input type="search" name="q" value="<?= e(getStr('q')) ?>" placeholder="Tìm cửa hàng, chủ shop hoặc email" aria-label="Tìm người bán">
        <button class="btn btn-primary">Tìm kiếm</button>
    </form>

    <div class="seller-grid">

        <?php foreach ($sellers as $s): ?>

            <article class="seller-card">

                <?= !$s['account_status'] ? tag('Đã khóa', false)
                    : tag($s['shop_status'] === 'active' ? 'Hoạt động' : 'Đình chỉ', $s['shop_status'] === 'active') ?>

                <?php if ($logo = productImage($s['logo'])): ?>
                    <img class="seller-logo" src="<?= e($logo) ?>" alt="">
                <?php else: ?>
                    <span class="seller-logo"><?= e(mb_strtoupper(mb_substr($s['shop_name'], 0, 1))) ?></span>
                <?php endif; ?>

                <h3><?= e($s['shop_name']) ?></h3>

                <div class="seller-facts">
                    <p><i class="fa-solid fa-user"></i> <?= e($s['fullname']) ?></p>
                    <p><i class="fa-solid fa-envelope"></i> <?= e($s['email']) ?></p>
                    <p><i class="fa-solid fa-phone"></i> <?= e($s['phone'] ?: 'Chưa có số') ?></p>
                </div>

                <dl>
                    <div><dt>Sản phẩm</dt><dd><?= (int) $s['products'] ?></dd></div>
                    <div><dt>Đơn hàng</dt><dd><?= (int) $s['orders'] ?></dd></div>
                    <div><dt>Đã bán</dt><dd><?= money($s['revenue']) ?></dd></div>
                </dl>

                <a class="btn btn-outline" href="?id=<?= (int) $s['id'] ?>">Xem chi tiết</a>

            </article>

        <?php endforeach; ?>

    </div>

    <?php if (!$sellers): ?><p>Không tìm thấy người bán.</p><?php endif; ?>

    <?= pager($hasNext) ?>

</section>

<?php pageEnd(); ?>