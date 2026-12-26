<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// Seller xem va phan hoi, khong sua hay xoa danh gia cua khach
$seller = requireRole('seller');
$sellerId = (int) $seller['id'];

handlePost(function ($action) use ($sellerId) {

    if ($action !== 'reply') {
        return null;
    }

    $reply = postText('reply');

    if (mb_strlen($reply) < 2 || mb_strlen($reply) > 1000) {
        throw new DomainException('Phản hồi phải từ 2 đến 1000 ký tự.');
    }

    $id = postInt('review_id');

    if (!dbVal(
        "SELECT r.id FROM reviews r JOIN products p ON p.id = r.product_id
         WHERE r.id = ? AND p.seller_id = ?",
        [$id, $sellerId]
    )) {
        abortPage(403, 'Đánh giá này không thuộc sản phẩm của bạn.');
    }

    dbRun("UPDATE reviews SET reply = ?, replied_at = NOW() WHERE id = ?", [$reply, $id]);

    return 'Đã gửi phản hồi.';

}, 'frontend/seller/danhgia.php');

[$reviews, $hasNext] = paginate(
    "SELECT r.*, p.name AS product_name, u.fullname
     FROM reviews r JOIN products p ON p.id = r.product_id
     JOIN users u ON u.id = r.user_id
     WHERE p.seller_id = ? AND r.status = 'visible'
     ORDER BY r.reply IS NOT NULL, r.id DESC",
    [$sellerId]
);

pageStart('Đánh giá của khách', 'Bạn có thể phản hồi, không thể sửa hoặc xóa đánh giá.');
?>

<?php if (!$reviews): ?>
    <div class="shopping-empty"><h2>Chưa có đánh giá nào</h2></div>
<?php endif; ?>

<?php foreach ($reviews as $r): ?>

    <section class="manage-panel">
        <strong><?= e($r['product_name']) ?></strong> <?= stars($r['rating']) ?>
        <p><?= nl2br(e($r['comment'])) ?></p>
        <small><?= e($r['fullname']) ?>, <?= e($r['created_at']) ?></small>
        <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="review_id" value="<?= (int) $r['id'] ?>">
            <div class="form-group">
                <label for="reply<?= (int) $r['id'] ?>">Phản hồi của cửa hàng</label>
                <textarea name="reply" id="reply<?= (int) $r['id'] ?>" rows="2" maxlength="1000"
                          required><?= e($r['reply']) ?></textarea>
            </div>
            <button class="btn btn-primary" name="action" value="reply">
                <?= $r['reply'] ? 'Sửa phản hồi' : 'Gửi phản hồi' ?></button>
        </form>
    </section>

<?php endforeach; ?>

<?= pager($hasNext) ?>

<?php pageEnd(); ?>
