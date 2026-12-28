<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================================
// NHAT KY HOAT DONG: mo bang ?trang=nhatky
// ========================================================

if (getStr('trang') === 'nhatky') {

// Chi xem: khong co chuc nang sua hay xoa nhat ky
requireRole('admin');

$keyword = '%' . getStr('q') . '%';

[$logs, $hasNext] = paginate(
    "SELECT * FROM audit_logs
     WHERE actor_name LIKE ? OR action LIKE ? OR target LIKE ? OR detail LIKE ?
     ORDER BY id DESC",
    [$keyword, $keyword, $keyword, $keyword]
);

$names = [
    'user_create' => 'Tạo tài khoản', 'user_update' => 'Sửa tài khoản',
    'user_lock' => 'Khóa tài khoản', 'user_unlock' => 'Mở khóa tài khoản',
    'user_role' => 'Đổi vai trò', 'user_delete' => 'Xóa tài khoản',
    'user_reset_otp' => 'Đặt lại mật khẩu bằng OTP',
    'user_reset_link' => 'Cấp liên kết đặt lại mật khẩu',
    'seller_approve' => 'Duyệt người bán', 'seller_reject' => 'Từ chối người bán',
    'shop_suspend' => 'Đình chỉ cửa hàng', 'shop_restore' => 'Khôi phục cửa hàng',
    'product_create' => 'Thêm sản phẩm', 'product_update' => 'Sửa sản phẩm',
    'product_toggle' => 'Ẩn hoặc hiện sản phẩm', 'product_delete' => 'Xóa sản phẩm',
    'product_approve' => 'Duyệt sản phẩm', 'product_reject' => 'Từ chối sản phẩm',
    'request_approve' => 'Duyệt yêu cầu', 'request_reject' => 'Từ chối yêu cầu',
    'refund_confirmed' => 'Cổng thanh toán hoàn tiền', 'refund_manual' => 'Ghi nhận hoàn tiền',
    'refund_wallet' => 'Hoàn tiền vào ví',
    'order_confirm' => 'Xác nhận đơn', 'order_ship' => 'Giao hàng',
    'order_receive' => 'Khách xác nhận nhận hàng',
    'order_complete' => 'Hoàn thành đơn', 'order_cancel' => 'Hủy đơn',
    'fulfilment_confirm' => 'Người bán xác nhận đơn', 'fulfilment_ship' => 'Người bán giao hàng',
    'fulfilment_deliver' => 'Người bán báo đã giao',
    'category_save' => 'Lưu danh mục', 'category_toggle' => 'Ẩn hoặc hiện danh mục',
    'category_delete' => 'Xóa danh mục', 'voucher_save' => 'Lưu voucher',
    'voucher_toggle' => 'Khóa hoặc mở voucher', 'voucher_delete' => 'Xóa voucher',
    'review_hide' => 'Ẩn đánh giá', 'review_show' => 'Hiện đánh giá',
    'review_dismiss' => 'Bỏ qua báo cáo', 'review_delete' => 'Xóa đánh giá',
    'settings_update' => 'Đổi cấu hình'
];

pageStart('Nhật ký hoạt động', 'Ghi lại các thao tác quan trọng, không thể sửa hoặc xóa.');
?>

<section class="manage-panel">

    <form method="GET" class="order-filter">
        <input type="hidden" name="trang" value="nhatky">
        <input type="search" name="q" value="<?= e(getStr('q')) ?>" placeholder="Tìm người, thao tác hoặc nội dung" aria-label="Tìm nhật ký">
        <button class="btn btn-primary">Tìm kiếm</button>
    </form>

    <div class="table-wrap"><table class="manage-table">
        <thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Thao tác</th><th>Đối tượng</th><th>Chi tiết</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $l): ?>
            <tr>
                <td><?= e($l['created_at']) ?></td>
                <td><strong><?= e($l['actor_name']) ?></strong><br><small><?= e($l['actor_role']) ?>, <?= e($l['ip']) ?></small></td>
                <td><?= e($names[$l['action']] ?? $l['action']) ?></td>
                <td><?= e($l['target']) ?></td>
                <td><?= e($l['detail']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="5">Chưa có nhật ký.</td></tr><?php endif; ?>
        </tbody>
    </table></div>

    <?= pager($hasNext) ?>

</section>

<?php
    pageEnd();
    exit;
}

// ========================================================
// TRANG CHINH
// ========================================================

requireRole('admin');

$texts = [
    'site_name' => ['Tên website', 60], 'site_phone' => ['Điện thoại', 20],
    'site_email' => ['Email liên hệ', 150], 'site_address' => ['Địa chỉ', 255]
];

$numbers = [
    'ship_fee' => 'Phí giao tiêu chuẩn (đ)', 'ship_express' => 'Phí giao nhanh (đ)',
    'ship_free_min' => 'Miễn phí giao tiêu chuẩn cho đơn từ (đ)',
    'return_days' => 'Số ngày được yêu cầu đổi trả'
];

$switches = [
    'pay_cod' => 'Nhận thanh toán khi giao hàng', 'pay_online' => 'Nhận thanh toán QR Demo',
    'moderate_products' => 'Duyệt sản phẩm của người bán trước khi hiển thị',
    'seller_voucher' => 'Cho người bán tạo voucher riêng'
];

handlePost(function ($action) use ($texts, $numbers, $switches) {

    if ($action !== 'save') {
        return null;
    }

    $values = ['policy' => mb_substr(postText('policy'), 0, 10000)];

    foreach ($texts as $key => [$label, $max]) {
        $values[$key] = mb_substr(postText($key), 0, $max);
    }

    $values['site_province'] = in_array(postText('site_province'), provinces(), true)
        ? postText('site_province') : '';

    foreach ($numbers as $key => $label) {

        $number = filter_var(postText($key), FILTER_VALIDATE_INT);

        if ($number === false || $number < 0 || $number > ($key === 'return_days' ? 365 : 1000000000)) {
            throw new DomainException($label . ' không hợp lệ.');
        }

        $values[$key] = (string) $number;
    }

    foreach ($switches as $key => $label) {
        $values[$key] = postText($key) === '1' ? '1' : '0';
    }

    if ($values['site_name'] === '') {
        throw new DomainException('Tên website không được để trống.');
    }

    if ($values['pay_cod'] === '0' && $values['pay_online'] === '0') {
        throw new DomainException('Phải bật ít nhất một phương thức thanh toán.');
    }

    $changed = [];

    foreach ($values as $key => $value) {

        if (setting($key) !== $value) {

            dbRun(
                "INSERT INTO settings (name, value) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE value = VALUES(value)", [$key, $value]
            );

            $changed[] = $key;
        }
    }

    if ($changed) {
        audit('settings_update', 'settings', implode(', ', $changed));
    }

    return 'Đã lưu cấu hình.';

}, 'frontend/admin/cauhinh.php');

pageStart('Cấu hình hệ thống', 'Thông tin và quy định dùng chung cho cả website.',
    '<button class="btn btn-primary" form="settingsForm" name="action" value="save">'
        . '<i class="fa-solid fa-floppy-disk"></i> Lưu cấu hình</button>');
?>

<form method="POST" id="settingsForm">

    <?= csrfField() ?>

    <section class="manage-panel">
        <h2>Thông tin website</h2>
        <div class="manage-form-grid">
            <?php foreach ($texts as $key => [$label, $max]): ?>
                <div class="form-group"><label for="<?= $key ?>"><?= $label ?></label>
                    <input name="<?= $key ?>" id="<?= $key ?>" maxlength="<?= $max ?>" value="<?= e(setting($key)) ?>">
                    <small><?= $key === 'site_name'
                        ? 'Hiện trên logo, chân trang, tab trình duyệt và tên ví.'
                        : 'Hiện ở chân trang.' ?></small></div>
            <?php endforeach; ?>
            <div class="form-group"><label for="site_province">Nơi bán của sản phẩm hệ thống</label>
                <?= provinceSelect('site_province', setting('site_province')) ?>
                <small>Dùng cho bộ lọc “Nơi bán”.</small></div>
        </div>
    </section>

    <section class="manage-panel">
        <h2>Thanh toán, vận chuyển và người bán</h2>
        <div class="manage-form-grid">
            <?php foreach ($numbers as $key => $label): ?>
                <div class="form-group"><label for="<?= $key ?>"><?= $label ?></label>
                    <input type="number" min="0" name="<?= $key ?>" id="<?= $key ?>" value="<?= e(setting($key)) ?>" required></div>
            <?php endforeach; ?>
        </div>
        <?php foreach ($switches as $key => $label): ?>
            <label class="confirm-money"><input type="checkbox" name="<?= $key ?>" value="1"
                <?= setting($key) === '1' ? 'checked' : '' ?>> <?= $label ?></label>
        <?php endforeach; ?>
    </section>

    <section class="manage-panel">
        <h2>Chính sách bán hàng</h2>
        <div class="form-group"><label for="policy">Nội dung</label>
            <textarea name="policy" id="policy" rows="8"><?= e(setting('policy')) ?></textarea></div>
        <button class="btn btn-primary" name="action" value="save">Lưu cấu hình</button>
    </section>

</form>

<?php pageEnd(); ?>