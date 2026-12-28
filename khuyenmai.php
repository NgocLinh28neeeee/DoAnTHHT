<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// Voucher rieng cua cua hang, tach biet voi voucher toan he thong
$seller = requireRole('seller');
$sellerId = (int) $seller['id'];
$allowed = setting('seller_voucher', '1') === '1';

handlePost(function ($action) use ($seller, $sellerId, $allowed) {

    if (!$allowed) {
        abortPage(403, 'Hệ thống đang tắt chức năng voucher của cửa hàng.');
    }

    requireActiveShop($seller);

    $id = postInt('id');

    if ($id > 0 && !dbVal(
        "SELECT id FROM vouchers WHERE id = ? AND seller_id = ? FOR UPDATE",
        [$id, $sellerId]
    )) {
        abortPage(403, 'Voucher này không thuộc cửa hàng của bạn.');
    }

    if ($action === 'toggle' && $id > 0) {
        dbRun("UPDATE vouchers SET status = 1 - status WHERE id = ?", [$id]);
        return 'Đã đổi trạng thái voucher.';
    }

    if ($action !== 'save') {
        return null;
    }

    $code = strtoupper(postText('code'));
    $type = postText('discount_type');
    $value = postInt('discount_value');
    $min = postInt('min_order');
    $max = postText('max_discount') === '' ? null : postInt('max_discount');
    $limit = postInt('usage_limit');

    $dates = [postText('start_date'), postText('end_date')];

    foreach ($dates as $date) {
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) {
            throw new DomainException('Ngày áp dụng không hợp lệ.');
        }
    }

    if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $code) ||
        !in_array($type, ['percent', 'fixed'], true) ||
        $value < 1 || $value > 1000000000 || ($type === 'percent' && $value > 100) ||
        $min > 1000000000 || ($max !== null && ($max < 1 || $max > 1000000000)) ||
        $limit < 1 || $limit > 1000000 || $dates[1] < $dates[0]) {

        throw new DomainException('Vui lòng kiểm tra lại thông tin voucher.');
    }

    if (dbVal("SELECT id FROM vouchers WHERE code = ? AND id <> ?", [$code, $id])) {
        throw new DomainException('Mã này đã được dùng, hãy chọn mã khác.');
    }

    if ($id > 0) {

        if ((int) dbVal("SELECT used_count FROM vouchers WHERE id = ?", [$id]) > $limit) {
            throw new DomainException('Giới hạn thấp hơn số lượt đã dùng.');
        }

        dbRun(
            "UPDATE vouchers SET code = ?, discount_type = ?, discount_value = ?,
                min_order = ?, max_discount = ?, usage_limit = ?,
                start_date = ?, end_date = ? WHERE id = ? AND seller_id = ?",
            [$code, $type, $value, $min, $max, $limit, $dates[0], $dates[1], $id, $sellerId]
        );

    } else {

        dbRun(
            "INSERT INTO vouchers (code, discount_type, discount_value, min_order,
                max_discount, usage_limit, start_date, end_date, status, seller_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)",
            [$code, $type, $value, $min, $max, $limit, $dates[0], $dates[1], $sellerId]
        );
    }

    return 'Đã lưu voucher.';

}, 'frontend/seller/khuyenmai.php');

$edit = getInt('edit') > 0
    ? dbRow("SELECT * FROM vouchers WHERE id = ? AND seller_id = ?", [getInt('edit'), $sellerId])
    : [
        'id' => 0, 'code' => '', 'discount_type' => 'percent', 'discount_value' => '',
        'min_order' => 0, 'max_discount' => '', 'usage_limit' => 100,
        'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+30 days'))
    ];

if (!$edit) {
    abortPage(404, 'Không tìm thấy voucher của cửa hàng bạn.');
}

// Form chi mo khi bam Tao hoac Sua
$showForm = $edit['id'] || getStr('new') === '1';

pageStart('Khuyến mãi của cửa hàng', 'Mã chỉ giảm giá trên sản phẩm của bạn.',
    $allowed ? '<a class="btn btn-primary" href="?new=1"><i class="fa-solid fa-plus"></i> Tạo voucher</a>' : '');
?>

<?php if (!$allowed): ?>

    <p class="detail-note">Quản trị viên đang tắt chức năng voucher của cửa hàng.</p>

<?php elseif ($showForm): ?>

    <section class="manage-panel">

        <h2><?= $edit['id'] ? 'Sửa voucher' : 'Tạo voucher' ?></h2>

        <form method="POST">

            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">

            <div class="manage-form-grid">
                <div class="form-group"><label for="code">Mã giảm giá</label>
                    <input name="code" id="code" maxlength="50" value="<?= e($edit['code']) ?>" required></div>
                <div class="form-group"><label for="type">Loại giảm</label>
                    <select name="discount_type" id="type">
                        <option value="percent">Theo phần trăm</option>
                        <option value="fixed" <?= $edit['discount_type'] === 'fixed' ? 'selected' : '' ?>>Theo số tiền</option>
                    </select></div>
                <?php foreach ([
                    'discount_value' => 'Giá trị giảm', 'min_order' => 'Tiền hàng tối thiểu của cửa hàng',
                    'max_discount' => 'Giảm tối đa (không bắt buộc)', 'usage_limit' => 'Số lượt dùng'
                ] as $key => $label): ?>
                    <div class="form-group"><label for="<?= $key ?>"><?= $label ?></label>
                        <input type="number" min="0" name="<?= $key ?>" id="<?= $key ?>"
                               value="<?= e($edit[$key]) ?>" <?= $key === 'max_discount' ? '' : 'required' ?>></div>
                <?php endforeach; ?>
                <?php foreach (['start_date' => 'Ngày bắt đầu', 'end_date' => 'Ngày kết thúc'] as $key => $label): ?>
                    <div class="form-group"><label for="<?= $key ?>"><?= $label ?></label>
                        <input type="date" name="<?= $key ?>" id="<?= $key ?>" value="<?= e($edit[$key]) ?>" required></div>
                <?php endforeach; ?>
            </div>

            <button class="btn btn-primary" name="action" value="save">Lưu voucher</button>
            <a class="btn btn-outline" href="<?= url('frontend/seller/khuyenmai.php') ?>">Hủy</a>

        </form>

    </section>

<?php endif; ?>

<section class="manage-panel">
    <div class="table-wrap">
        <table class="manage-table">
            <thead><tr><th>Mã</th><th>Giảm giá</th><th>Đã dùng</th><th>Thời gian</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
            <tbody>
            <?php $vouchers = dbAll("SELECT * FROM vouchers WHERE seller_id = ? ORDER BY id DESC", [$sellerId]); ?>
            <?php foreach ($vouchers as $v): ?>
                <tr>
                    <td><strong><?= e($v['code']) ?></strong></td>
                    <td><?= $v['discount_type'] === 'percent' ? (int) $v['discount_value'] . '%' : money($v['discount_value']) ?></td>
                    <td><?= (int) $v['used_count'] ?> / <?= (int) $v['usage_limit'] ?>
                        <span class="use-bar"><i style="width: <?= min(100, round(
                            $v['used_count'] * 100 / max(1, $v['usage_limit'])
                        )) ?>%"></i></span></td>
                    <td><?= e(date('d/m/Y', strtotime($v['start_date']))) ?> đến
                        <?= e(date('d/m/Y', strtotime($v['end_date']))) ?></td>
                    <td><?= tag($v['status'] ? 'Đang bật' : 'Đã tắt', $v['status']) ?></td>
                    <td><form method="POST" class="table-actions">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                        <a class="action-icon is-edit" href="?edit=<?= (int) $v['id'] ?>"
                           title="Sửa" aria-label="Sửa"><i class="fa-solid fa-pen"></i></a>
                        <button class="action-icon is-view" name="action" value="toggle"
                                title="<?= $v['status'] ? 'Tắt' : 'Bật' ?>" aria-label="<?= $v['status'] ? 'Tắt' : 'Bật' ?>">
                            <i class="fa-solid <?= $v['status'] ? 'fa-lock' : 'fa-lock-open' ?>"></i></button>
                    </form></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$vouchers): ?><tr><td colspan="6">Bạn chưa tạo voucher nào.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php pageEnd(); ?>