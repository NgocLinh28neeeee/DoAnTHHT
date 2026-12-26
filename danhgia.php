<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

requireRole('admin');

handlePost(function ($action) {

    $id = postInt('review_id');

    $review = dbRow("SELECT * FROM reviews WHERE id = ? FOR UPDATE", [$id]);

    if (!$review) {
        throw new DomainException('Đánh giá không tồn tại.');
    }

    if ($action === 'hide') {

        $reason = mb_substr(postText('reason'), 0, 255);

        if ($reason === '') {
            throw new DomainException('Vui lòng nhập lý do ẩn.');
        }

        dbRun("UPDATE reviews SET status = 'hidden', hidden_reason = ? WHERE id = ?", [$reason, $id]);
        dbRun("UPDATE review_reports SET status = 'resolved' WHERE review_id = ?", [$id]);
        audit('review_hide', 'review#' . $id, $reason);

        return 'Đã ẩn đánh giá.';
    }

    if ($action === 'show') {

        dbRun("UPDATE reviews SET status = 'visible', hidden_reason = NULL WHERE id = ?", [$id]);
        audit('review_show', 'review#' . $id);

        return 'Đã hiện lại đánh giá.';
    }

    if ($action === 'dismiss') {

        dbRun("UPDATE review_reports SET status = 'dismissed' WHERE review_id = ? AND status = 'open'", [$id]);
        audit('review_dismiss', 'review#' . $id);

        return 'Đã bỏ qua báo cáo.';
    }

    if ($action === 'delete') {

        dbRun("DELETE FROM review_reports WHERE review_id = ?", [$id]);
        dbRun("DELETE FROM reviews WHERE id = ?", [$id]);
        audit('review_delete', 'review#' . $id, $review['comment']);

        return 'Đã xóa đánh giá.';
    }

    return null;

}, 'frontend/admin/danhgia.php');

$filter = getStr('filter');

[$reviews, $hasNext] = paginate(
    "SELECT r.*, p.name AS product_name, u.fullname, u.email,
            (SELECT GROUP_CONCAT(reason SEPARATOR '; ') FROM review_reports t
             WHERE t.review_id = r.id AND t.status = 'open') AS reports
     FROM reviews r JOIN products p ON p.id = r.product_id JOIN users u ON u.id = r.user_id
     WHERE (? <> 'hidden' OR r.status = 'hidden')
     AND (? <> 'reported' OR EXISTS (SELECT 1 FROM review_reports t
        WHERE t.review_id = r.id AND t.status = 'open'))
     ORDER BY reports IS NOT NULL DESC, r.id DESC",
    [$filter, $filter]
);

pageStart('Đánh giá', 'Kiểm duyệt đánh giá và xử lý báo cáo vi phạm.');
?>

<div class="product-filters">
    <?php foreach (['' => 'Tất cả', 'reported' => 'Bị báo cáo', 'hidden' => 'Đang ẩn'] as $k => $label): ?>
        <a href="?filter=<?= $k ?>" class="<?= $filter === $k ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$reviews): ?><div class="shopping-empty"><h2>Không có đánh giá nào</h2></div><?php endif; ?>

<?php foreach ($reviews as $r): ?>

    <section class="manage-panel">
        <strong><?= e($r['product_name']) ?></strong> <?= stars($r['rating']) ?>
        <?= $r['status'] === 'hidden' ? tag('Đang ẩn: ' . $r['hidden_reason'], false) : '' ?>
        <p><?= nl2br(e($r['comment'])) ?></p>
        <small><?= e($r['fullname']) ?> (<?= e($r['email']) ?>), <?= e($r['created_at']) ?></small>
        <?php if ($r['reply']): ?><p>Người bán: <?= e($r['reply']) ?></p><?php endif; ?>
        <?php if ($r['reports']): ?><p class="alert alert-error">Bị báo cáo: <?= e($r['reports']) ?></p><?php endif; ?>
        <form method="POST" class="order-filter">
            <?= csrfField() ?>
            <input type="hidden" name="review_id" value="<?= (int) $r['id'] ?>">
            <?php if ($r['status'] === 'visible'): ?>
                <input name="reason" maxlength="255" placeholder="Lý do ẩn" aria-label="Lý do ẩn">
                <button class="btn btn-outline" name="action" value="hide">Ẩn</button>
            <?php else: ?>
                <button class="btn btn-outline" name="action" value="show">Hiện lại</button>
            <?php endif; ?>
            <?php if ($r['reports']): ?><button class="btn btn-outline" name="action" value="dismiss">Bỏ qua báo cáo</button><?php endif; ?>
            <button class="btn btn-danger-outline" name="action" value="delete"
                    onclick="return confirm('Xóa hẳn đánh giá này?')">Xóa</button>
        </form>
    </section>

<?php endforeach; ?>

<?= pager($hasNext) ?>

<?php pageEnd(); ?>
