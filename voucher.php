<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

$user = requireRole('customer');
$userId = (int) $user['id'];

$usable = "v.status = 1 AND CURDATE() BETWEEN v.start_date AND v.end_date
    AND v.used_count < v.usage_limit";

handlePost(function ($action) use ($userId, $usable) {

    $id = postInt('voucher_id');

    if ($action === 'save') {

        if (!dbVal("SELECT id FROM vouchers v WHERE v.id = ? AND $usable", [$id])) {
            throw new DomainException('Voucher không còn hiệu lực.');
        }

        dbRun(
            "INSERT IGNORE INTO voucher_saves (user_id, voucher_id) VALUES (?, ?)",
            [$userId, $id]
        );

        return 'Đã lưu voucher. Bạn chọn mã này khi đặt hàng nhé.';
    }

    if ($action === 'remove') {

        dbRun(
            "DELETE FROM voucher_saves WHERE user_id = ? AND voucher_id = ?",
            [$userId, $id]
        );

        return 'Đã bỏ lưu voucher.';
    }

    return null;

}, 'frontend/shopping/voucher.php');

$vouchers = dbAll(
    "SELECT v.*, s.name AS shop_name, vs.user_id AS saved
     FROM vouchers v
     LEFT JOIN shops s ON s.seller_id = v.seller_id
     LEFT JOIN voucher_saves vs ON vs.voucher_id = v.id AND vs.user_id = ?
     WHERE $usable AND (v.seller_id IS NULL OR s.status = 'active')
     ORDER BY vs.user_id IS NULL, v.end_date",
    [$userId]
);

pageStart('Voucher của tôi', 'Lưu mã để dùng nhanh khi đặt hàng.');
?>

<?php if (!$vouchers): ?>
    <div class="shopping-empty"><h2>Hiện chưa có voucher nào</h2></div>
<?php endif; ?>

<div class="voucher-grid">

    <?php foreach ($vouchers as $v): ?>

        <article class="voucher-card">

            <strong><?= $v['discount_type'] === 'percent'
                ? 'Giảm ' . (int) $v['discount_value'] . '%'
                : 'Giảm ' . money($v['discount_value']) ?></strong>

            <code><?= e($v['code']) ?></code>

            <p>
                Đơn từ <?= money($v['min_order']) ?>
                <?= $v['max_discount'] !== null
                    ? ', tối đa ' . money($v['max_discount']) : '' ?>.
                <br><?= $v['shop_name'] !== null
                    ? 'Chỉ dùng cho ' . e($v['shop_name'])
                    : 'Dùng cho mọi cửa hàng' ?>.
                <br>Hết hạn <?= e($v['end_date']) ?>.
            </p>

            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="voucher_id" value="<?= (int) $v['id'] ?>">
                <button class="btn <?= $v['saved'] ? 'btn-outline' : 'btn-primary' ?>"
                        name="action" value="<?= $v['saved'] ? 'remove' : 'save' ?>">
                    <?= $v['saved'] ? 'Bỏ lưu' : 'Lưu mã' ?>
                </button>
            </form>

        </article>

    <?php endforeach; ?>

</div>

<?php pageEnd(); ?>
