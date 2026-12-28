<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

$seller = requireRole('seller');
$sellerId = (int) $seller['id'];
$shop = shopOf($sellerId);
$newLogo = null;

handlePost(function ($action) use ($sellerId, $shop, &$newLogo) {

    if ($action !== 'save') {
        return null;
    }

    $name = postText('name');
    $description = postText('description');
    $phoneText = postText('phone');
    $phone = vnPhone($phoneText);
    $email = postText('email');
    $address = postText('address');
    $province = in_array(postText('province'), provinces(), true)
        ? postText('province') : '';

    if (mb_strlen($name) < 3 || mb_strlen($name) > 150) {
        throw new DomainException('Tên cửa hàng phải từ 3 đến 150 ký tự.');
    }

    if ($phoneText !== '' && $phone === '') {
        throw new DomainException(PHONE_ERROR);
    }

    if (mb_strlen($description) > 2000 || mb_strlen($address) > 255 ||
        ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150))) {
        throw new DomainException('Vui lòng kiểm tra lại thông tin liên hệ.');
    }

    $newLogo = uploadProductImage($_FILES['logo'] ?? null);

    // Trang thai va ghi chu vi pham chi Admin duoc sua, khong nhan tu form
    dbRun(
        "UPDATE shops SET name = ?, description = ?, phone = ?, email = ?,
            address = ?, province = ?, logo = ? WHERE seller_id = ?",
        [$name, $description, $phone, $email, $address, $province, $newLogo ?? $shop['logo'], $sellerId]
    );

    $newLogo = null;

    return 'Đã lưu thông tin cửa hàng.';

}, function () use (&$newLogo) {

    if ($newLogo && is_file(ROOT . '/frontend/images/' . $newLogo)) {
        unlink(ROOT . '/frontend/images/' . $newLogo);
    }

    return 'frontend/seller/cuahang.php';
});

$logo = productImage($shop['logo']);

pageStart('Cài đặt cửa hàng', '', '<a class="btn btn-outline" href="'
    . e(url('frontend/products/cuahang.php?id=' . $sellerId)) . '">Xem trang cửa hàng</a>');
?>

<?php if ($shop['status'] !== 'active'): ?>
    <div class="alert alert-error">Cửa hàng đang bị tạm đình chỉ: <?= e($shop['violation_note']) ?></div>
<?php else: ?>
    <div class="alert alert-success">Cửa hàng đang hoạt động bình thường.</div>
<?php endif; ?>

<section class="manage-panel">
    <form method="POST" enctype="multipart/form-data">
        <?= csrfField() ?>
        <div class="manage-form-grid">
            <div class="form-group"><label for="name">Tên cửa hàng</label>
                <input name="name" id="name" maxlength="150" value="<?= e($shop['name']) ?>" required></div>
            <div class="form-group"><label for="phone">Điện thoại liên hệ</label>
                <input type="tel" name="phone" id="phone" value="<?= e($shop['phone']) ?>"></div>
            <div class="form-group"><label for="email">Email liên hệ</label>
                <input type="email" name="email" id="email" value="<?= e($shop['email']) ?>">
                <small>Chỉ quản trị viên nhìn thấy.</small></div>
            <div class="form-group"><label for="address">Địa chỉ kinh doanh</label>
                <input name="address" id="address" maxlength="255" value="<?= e($shop['address']) ?>"></div>
            <div class="form-group"><label for="province">Nơi bán</label>
                <?= provinceSelect('province', $shop['province']) ?>
                <small>Khách dùng để lọc sản phẩm theo tỉnh, thành phố.</small></div>
            <div class="form-group"><label for="productImageInput">Logo cửa hàng</label>
                <input type="file" name="logo" id="productImageInput" accept="image/jpeg,image/png,image/webp">
                <img id="imagePreview" class="upload-preview" alt="Logo" <?= $logo ? 'src="' . e($logo) . '"' : 'hidden' ?>></div>
            <div class="form-group"><label for="description">Mô tả cửa hàng</label>
                <textarea name="description" id="description" rows="6" maxlength="2000"><?= e($shop['description']) ?></textarea></div>
        </div>
        <button class="btn btn-primary" name="action" value="save">Lưu thay đổi</button>
    </form>
</section>

<?php pageEnd(); ?>