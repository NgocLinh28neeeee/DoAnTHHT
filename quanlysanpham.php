<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================================
// TON KHO CUA NGUOI BAN: mo bang ?trang=tonkho
// ========================================================

if (getStr('trang') === 'tonkho') {

$seller = requireRole('seller');
$sellerId = (int) $seller['id'];

handlePost(function ($action) use ($seller, $sellerId) {

    if ($action !== 'adjust') {
        return null;
    }

    requireActiveShop($seller);

    $productId = postInt('product_id');
    $variantId = postInt('variant_id');
    $change = filter_var(postText('change'), FILTER_VALIDATE_INT);

    if (!dbVal(
        "SELECT id FROM products WHERE id = ? AND seller_id = ? FOR UPDATE",
        [$productId, $sellerId]
    )) {
        abortPage(403, 'Sản phẩm này không thuộc cửa hàng của bạn.');
    }

    if ($change === false || $change === 0 || abs($change) > 1000000) {
        throw new DomainException('Nhập số lượng thay đổi, ví dụ 10 hoặc -3.');
    }

    $ids = array_map('intval', array_column(variantsOf($productId), 'id'));

    if ($ids ? !in_array($variantId, $ids, true) : $variantId !== 0) {
        throw new DomainException('Phân loại không hợp lệ.');
    }

    $reason = postText('reason');

    changeStock($productId, $variantId, $change,
        mb_substr($reason !== '' ? $reason : 'Điều chỉnh tồn kho', 0, 200));

    return 'Đã cập nhật tồn kho.';

}, 'frontend/products/quanlysanpham.php?trang=tonkho');

$filter = getStr('filter');

$rows = dbAll(
    "SELECT p.id, p.name, p.sku, COALESCE(v.id, 0) AS variant_id,
            v.name AS variant_name, COALESCE(v.stock, p.stock) AS stock
     FROM products p LEFT JOIN product_variants v ON v.product_id = p.id
     WHERE p.seller_id = ?"
        . ($filter === 'low' ? ' AND COALESCE(v.stock, p.stock) BETWEEN 1 AND 5' : '')
        . ($filter === 'out' ? ' AND COALESCE(v.stock, p.stock) = 0' : '')
        . " ORDER BY stock, p.name",
    [$sellerId]
);

[$logs, $hasNext] = paginate(
    "SELECT l.*, p.name, u.id = p.seller_id AS mine
     FROM stock_logs l JOIN products p ON p.id = l.product_id
     LEFT JOIN users u ON u.id = l.user_id
     WHERE p.seller_id = ? ORDER BY l.id DESC",
    [$sellerId]
);

pageStart('Tồn kho', 'Sắp hết hàng là còn từ 1 đến 5 sản phẩm.');
?>

<div class="product-filters">
    <?php foreach (['' => 'Tất cả', 'low' => 'Sắp hết hàng', 'out' => 'Hết hàng'] as $k => $label): ?>
        <a href="?trang=tonkho&amp;filter=<?= $k ?>" class="<?= $filter === $k ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
</div>

<section class="manage-panel">
    <div class="table-wrap">
        <table class="manage-table">
            <thead><tr><th>Sản phẩm</th><th>Phân loại</th><th>Tồn kho</th><th>Nhập thêm hoặc trừ bớt</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?= e($r['name']) ?></strong><br><small><?= e($r['sku']) ?></small></td>
                    <td><?= e($r['variant_name'] ?? 'Không có') ?></td>
                    <td><?= (int) $r['stock'] === 0 ? tag('Hết hàng', false)
                        : ((int) $r['stock'] <= 5 ? tag('Còn ' . (int) $r['stock'], false)
                            : (int) $r['stock']) ?></td>
                    <td><form method="POST" class="table-actions">
                        <?= csrfField() ?>
                        <input type="hidden" name="product_id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="variant_id" value="<?= (int) $r['variant_id'] ?>">
                        <input type="number" name="change" required placeholder="+10" aria-label="Số lượng thay đổi">
                        <input name="reason" maxlength="200" placeholder="Lý do" aria-label="Lý do">
                        <button class="action-edit" name="action" value="adjust">Lưu</button>
                    </form></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="4">Không có sản phẩm phù hợp.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="manage-panel">
    <h2>Lịch sử thay đổi</h2>
    <div class="table-wrap">
        <table class="manage-table">
            <thead><tr><th>Thời gian</th><th>Sản phẩm</th><th>Thay đổi</th><th>Còn lại</th><th>Lý do</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $l): ?>
                <tr>
                    <td><?= e($l['created_at']) ?></td>
                    <td><?= e($l['name']) ?></td>
                    <td><?= sprintf('%+d', $l['change_qty']) ?></td>
                    <td><?= (int) $l['stock_after'] ?></td>
                    <td><?= e($l['reason']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$logs): ?><tr><td colspan="5">Chưa có thay đổi nào.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= pager($hasNext) ?>
</section>

<?php
    pageEnd();
    exit;
}

// ========================================================
// TRANG CHINH
// ========================================================

// ========================================
// QUAN LY SAN PHAM: ADMIN (TAT CA) VA SELLER (CUA MINH)
// ========================================

$user = requireRole(['admin', 'seller']);

$userId = (int) $user['id'];
$isAdmin = $user['role'] === 'admin';

// Chi lay san pham nguoi nay duoc phep quan ly
function managedProduct($id, $isAdmin, $userId, $lock = false)
{
    return dbRow(
        "SELECT * FROM products WHERE id = ? AND (? = 1 OR seller_id = ?)"
            . ($lock ? ' FOR UPDATE' : ''),
        [(int) $id, $isAdmin ? 1 : 0, $userId]
    );
}

// Moi dong: "Do - M | 10"
function parseVariants($text)
{
    $result = [];

    foreach (preg_split('/\R/', $text) as $line) {

        if (trim($line) === '') {
            continue;
        }

        $parts = array_map('trim', explode('|', $line));

        if (count($parts) !== 2 || $parts[0] === '' ||
            mb_strlen($parts[0]) > 100 || !ctype_digit($parts[1]) ||
            (int) $parts[1] > 1000000) {

            throw new DomainException(
                'Phân loại phải viết theo mẫu: Đỏ - M | 10'
            );
        }

        if (isset($result[$parts[0]])) {
            throw new DomainException('Phân loại bị trùng: ' . $parts[0]);
        }

        $result[$parts[0]] = (int) $parts[1];
    }

    if (count($result) > 50) {
        throw new DomainException('Mỗi sản phẩm tối đa 50 phân loại.');
    }

    return $result;
}

function variantText($productId)
{
    return implode("\n", array_map(function ($v) {
        return $v['name'] . ' | ' . $v['stock'];
    }, variantsOf($productId)));
}

$newImage = null;

handlePost(function ($action) use ($user, $userId, $isAdmin, &$newImage) {

    $id = postInt('id');
    $product = null;

    if ($id > 0) {

        $product = managedProduct($id, $isAdmin, $userId, true);

        if (!$product) {
            abortPage(403, 'Bạn không có quyền với sản phẩm này.');
        }
    }

    // ---- Duyet hoac tu choi: chi Admin ----

    if ($action === 'approve' || $action === 'reject') {

        if (!$isAdmin) {
            abortPage(403, 'Chỉ quản trị viên được duyệt sản phẩm.');
        }

        $note = postText('approval_note');

        if (!$product) {
            return null;
        }

        if ($action === 'reject' && $note === '') {
            throw new DomainException('Vui lòng nhập lý do từ chối.');
        }

        dbRun(
            "UPDATE products SET approval = ?, approval_note = ? WHERE id = ?",
            [
                $action === 'approve' ? 'approved' : 'rejected',
                $action === 'approve' ? null : mb_substr($note, 0, 500),
                $id
            ]
        );

        audit('product_' . $action, 'product#' . $id, $product['name'] . ' ' . $note);

        return $action === 'approve'
            ? 'Đã duyệt sản phẩm.' : 'Đã từ chối sản phẩm.';
    }

    requireActiveShop($user);

    // ---- An hoac hien ----

    if ($action === 'toggle' && $product) {

        dbRun("UPDATE products SET status = 1 - status WHERE id = ?", [$id]);

        audit('product_toggle', 'product#' . $id, $product['name']);

        return 'Đã cập nhật trạng thái sản phẩm.';
    }

    // ---- Xoa: chi khi chua co trong don hang nao ----

    if ($action === 'delete' && $product) {

        if (dbVal(
            "SELECT 1 FROM order_items WHERE product_id = ? LIMIT 1", [$id]
        )) {
            throw new DomainException(
                'Sản phẩm đã có trong đơn hàng nên không thể xóa. '
                . 'Bạn hãy ẩn sản phẩm.'
            );
        }

        foreach (['cart_items', 'favorites', 'product_variants', 'stock_logs'] as $table) {
            dbRun("DELETE FROM $table WHERE product_id = ?", [$id]);
        }

        dbRun("DELETE FROM products WHERE id = ?", [$id]);

        audit('product_delete', 'product#' . $id,
            $product['sku'] . ' ' . $product['name']);

        return 'Đã xóa sản phẩm.';
    }

    if ($action !== 'save') {
        return null;
    }

    // ---- Them hoac sua ----

    $name = postText('name');
    $sku = strtoupper(postText('sku'));
    $description = postText('description');
    $categoryId = postInt('category_id');

    $price = filter_var(postText('price'), FILTER_VALIDATE_INT);
    $stock = filter_var(postText('stock'), FILTER_VALIDATE_INT);

    $oldPrice = postText('old_price') === ''
        ? null
        : filter_var(postText('old_price'), FILTER_VALIDATE_INT);

    if ($name === '' || mb_strlen($name) > 255) {
        throw new DomainException('Tên sản phẩm không hợp lệ.');
    }

    if (!preg_match('/^[A-Z0-9_-]{1,50}$/', $sku)) {
        throw new DomainException('Mã sản phẩm không hợp lệ.');
    }

    // Trung voi gioi han mot ty dong cua don hang
    if ($price === false || $price < 0 || $price > 1000000000) {
        throw new DomainException('Giá bán phải từ 0 đến 1 tỷ đồng.');
    }

    if ($oldPrice === false || ($oldPrice !== null &&
        ($oldPrice <= $price || $oldPrice > 10000000000))) {
        throw new DomainException('Giá cũ phải lớn hơn giá bán.');
    }

    if ($stock === false || $stock < 0 || $stock > 1000000000) {
        throw new DomainException('Số lượng tồn kho không hợp lệ.');
    }

    if (!dbVal("SELECT id FROM categories WHERE id = ?", [$categoryId])) {
        throw new DomainException('Danh mục không tồn tại.');
    }

    if (dbVal(
        "SELECT id FROM products WHERE sku = ? AND id <> ?", [$sku, $id]
    )) {
        throw new DomainException('Mã sản phẩm SKU đã tồn tại.');
    }

    $variants = parseVariants((string) ($_POST['variants'] ?? ''));

    $newImage = uploadProductImage($_FILES['image'] ?? null);

    $image = $newImage ?? ($product['image'] ?? null);

    // Seller doi noi dung thi phai duyet lai; khong nhan trang thai duyet tu form
    $approval = $product['approval'] ?? 'approved';

    $changed = !$product || $newImage !== null
        || $product['name'] !== $name
        || (string) $product['description'] !== $description
        || (int) $product['category_id'] !== $categoryId;

    if (!$isAdmin && $changed && setting('moderate_products', '1') === '1') {
        $approval = 'pending';
    }

    $status = postText('status') === '1' ? 1 : 0;

    // Chi Admin duoc dat san pham noi bat
    $featured = $isAdmin
        ? (postText('featured') === '1' ? 1 : 0)
        : (int) ($product['featured'] ?? 0);

    if ($product) {

        dbRun(
            "UPDATE products SET category_id = ?, sku = ?, name = ?, price = ?,
                old_price = ?, image = ?, description = ?, featured = ?,
                status = ?, approval = ?,
                approval_note = IF(? = 'rejected', approval_note, NULL)
             WHERE id = ?",
            [
                $categoryId, $sku, $name, $price, $oldPrice, $image,
                $description, $featured, $status, $approval, $approval, $id
            ]
        );

    } else {

        // Chu so huu: Seller luon la chinh minh
        $sellerId = $isAdmin ? postInt('seller_id') : $userId;

        if ($isAdmin && $sellerId > 0 && !dbVal(
            "SELECT id FROM users WHERE id = ? AND role = 'seller' AND status = 1",
            [$sellerId]
        )) {
            throw new DomainException('Người bán không hợp lệ.');
        }

        dbRun(
            "INSERT INTO products
                (category_id, seller_id, sku, name, price, old_price, stock,
                 image, description, featured, status, approval)
             VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?)",
            [
                $categoryId, $sellerId ?: null, $sku, $name, $price, $oldPrice,
                $image, $description, $featured, $status, $approval
            ]
        );

        $id = (int) $GLOBALS['conn']->insert_id;
    }

    // ---- Ton kho: cong/tru phan chenh lech de khong ghi de don vua dat ----

    $current = variantsOf($id);

    if ($variants || $current) {

        $before = [];

        try {
            $before = parseVariants((string) ($_POST['variants_old'] ?? ''));
        } catch (DomainException $ex) {
            $before = [];
        }

        $byName = array_column($current, null, 'name');

        // Bat dau dung phan loai: dua ton kho chung ve 0
        if (!$current) {
            changeStock($id, 0,
                -(int) dbVal("SELECT stock FROM products WHERE id = ?", [$id]),
                'Chuyển sang phân loại');
        }

        foreach ($variants as $variantName => $quantity) {

            if (isset($byName[$variantName])) {

                changeStock(
                    $id,
                    $byName[$variantName]['id'],
                    $quantity - ($before[$variantName]
                        ?? (int) $byName[$variantName]['stock']),
                    'Cập nhật sản phẩm'
                );

            } else {

                dbRun(
                    "INSERT INTO product_variants (product_id, name) VALUES (?, ?)",
                    [$id, (string) $variantName]
                );

                changeStock($id, (int) $GLOBALS['conn']->insert_id,
                    $quantity, 'Thêm phân loại');
            }
        }

        foreach ($byName as $variantName => $v) {

            if (!isset($variants[$variantName])) {

                changeStock($id, $v['id'], -(int) $v['stock'], 'Xóa phân loại');

                dbRun("DELETE FROM cart_items WHERE variant_id = ?", [(int) $v['id']]);
                dbRun("DELETE FROM product_variants WHERE id = ?", [(int) $v['id']]);
            }
        }

    } else {

        changeStock(
            $id,
            0,
            $stock - ($product ? postInt('stock_old') : 0),
            $product ? 'Cập nhật sản phẩm' : 'Nhập kho lần đầu'
        );
    }

    audit($product ? 'product_update' : 'product_create',
        'product#' . $id, $sku . ' ' . $name);

    $newImage = null;

    return $approval === 'pending'
        ? 'Đã lưu. Sản phẩm đang chờ quản trị viên duyệt.'
        : 'Đã lưu sản phẩm.';

}, function () use (&$newImage) {

    // Luu that bai thi xoa anh vua tai len
    if ($newImage && is_file(ROOT . '/frontend/images/' . $newImage)) {
        unlink(ROOT . '/frontend/images/' . $newImage);
    }

    $failed = $_SESSION['shop_message']['error'] ?? false;
    $id = postInt('id');

    return 'frontend/products/quanlysanpham.php' . ($failed && $id && postText('action') === 'save'
        ? '?edit=' . $id : '');
});

// ========================================
// DU LIEU HIEN THI
// ========================================

$edit = [
    'id' => 0, 'category_id' => '', 'sku' => '', 'name' => '', 'price' => '',
    'old_price' => '', 'stock' => 0, 'description' => '', 'image' => '',
    'featured' => 0, 'status' => 1, 'approval' => 'approved', 'approval_note' => null
];

if (getInt('edit') > 0) {

    $edit = managedProduct(getInt('edit'), $isAdmin, $userId);

    if (!$edit) {
        abortPage(404, 'Không tìm thấy sản phẩm bạn được phép chỉnh sửa.');
    }
}

$variantValue = $edit['id'] ? variantText($edit['id']) : '';

$approvals = [
    'approved' => 'Đã duyệt', 'pending' => 'Chờ duyệt', 'rejected' => 'Bị từ chối'
];

$approval = isset($approvals[getStr('approval')]) ? getStr('approval') : '';
$sellerFilter = $isAdmin ? getInt('seller') : 0;
$keyword = '%' . getStr('q') . '%';

[$products, $hasNext] = paginate(
    "SELECT p.*, c.name AS category_name, s.name AS shop_name
     FROM products p
     JOIN categories c ON c.id = p.category_id
     LEFT JOIN shops s ON s.seller_id = p.seller_id
     WHERE (? = 1 OR p.seller_id = ?) AND (? = 0 OR p.seller_id = ?)
     AND (p.name LIKE ? OR p.sku LIKE ?) AND (? = '' OR p.approval = ?)
     ORDER BY p.approval = 'pending' DESC, p.id DESC",
    [
        $isAdmin ? 1 : 0, $userId, $sellerFilter, $sellerFilter,
        $keyword, $keyword, $approval, $approval
    ]
);

$stats = dbRow(
    "SELECT COUNT(*) AS total, SUM(status = 1) AS active,
            SUM(stock = 0) AS out_stock, SUM(approval = 'pending') AS waiting
     FROM products WHERE (? = 1 OR seller_id = ?)",
    [$isAdmin ? 1 : 0, $userId]
);

pageStart(
    'Quản lý sản phẩm',
    $isAdmin
        ? 'Toàn bộ sản phẩm trên hệ thống.'
        : 'Chỉ gồm sản phẩm của cửa hàng bạn.',
    '<a class="btn btn-primary" href="' . e(url('frontend/products/quanlysanpham.php'))
        . '#product-form"><i class="fa-solid fa-plus"></i> Thêm sản phẩm</a>'
);
?>

<div class="manage-stats">
    <?php foreach ([
        'total' => 'Tổng sản phẩm', 'active' => 'Bật bán',
        'out_stock' => 'Hết hàng', 'waiting' => 'Chờ duyệt'
    ] as $key => $label): ?>
        <div><span><?= $label ?></span><strong><?= (int) $stats[$key] ?></strong></div>
    <?php endforeach; ?>
</div>

<section class="manage-panel">

    <h2>Danh sách sản phẩm</h2>

    <form method="GET" class="order-filter">
        <?php if ($sellerFilter): ?>
            <input type="hidden" name="seller" value="<?= $sellerFilter ?>">
        <?php endif; ?>
        <input type="search" name="q" value="<?= e(getStr('q')) ?>"
               placeholder="Tìm tên hoặc mã sản phẩm" aria-label="Tìm sản phẩm">
        <select name="approval" aria-label="Trạng thái duyệt">
            <option value="">Mọi trạng thái duyệt</option>
            <?php foreach ($approvals as $key => $label): ?>
                <option value="<?= $key ?>" <?= $approval === $key ? 'selected' : '' ?>>
                    <?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary">Tìm kiếm</button>
        <a class="btn btn-outline" href="<?= url('frontend/products/quanlysanpham.php') ?>">Tất cả</a>
    </form>

    <div class="table-wrap">
        <table class="manage-table">
            <thead>
                <tr><th>Sản phẩm</th><th>Danh mục</th><th>Giá bán</th>
                    <th>Tồn kho</th><th>Trạng thái</th><th>Thao tác</th></tr>
            </thead>
            <tbody>
            <?php foreach ($products as $p): ?>
                <?php $image = productImage($p['image']); ?>
                <tr>
                    <td><div class="table-product">
                        <?php if ($image): ?><img src="<?= e($image) ?>" alt=""><?php endif; ?>
                        <div>
                            <strong><?= e($p['name']) ?></strong>
                            <small><?= e($p['sku']) ?></small>
                            <?php if ($isAdmin): ?>
                                <small><?= e($p['shop_name'] ?? 'Hệ thống') ?></small>
                            <?php endif; ?>
                        </div>
                    </div></td>
                    <td><?= e($p['category_name']) ?></td>
                    <td class="table-price"><?= money($p['price']) ?></td>
                    <td><?= (int) $p['stock'] ?></td>
                    <td>
                        <?= tag($p['status'] ? 'Đang bán' : 'Đang ẩn', $p['status']) ?>
                        <?php if ($p['approval'] !== 'approved'): ?>
                            <?= tag($approvals[$p['approval']] ?? $p['approval'], false) ?>
                            <br><small><?= e($p['approval_note']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="POST" class="table-actions">
                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <a class="action-edit"
                               href="?edit=<?= (int) $p['id'] ?>#product-form">Sửa</a>
                            <button class="action-hide" name="action" value="toggle">
                                <?= $p['status'] ? 'Ẩn' : 'Hiện' ?></button>
                            <button class="action-hide" name="action" value="delete"
                                    onclick="return confirm('Xóa hẳn sản phẩm này?')">Xóa</button>
                            <?php if ($isAdmin && $p['approval'] !== 'approved'): ?>
                                <button class="action-edit" name="action" value="approve">Duyệt</button>
                            <?php endif; ?>
                        </form>
                        <?php if ($isAdmin && $p['approval'] === 'pending'): ?>
                            <form method="POST" class="table-actions">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                <input name="approval_note" maxlength="500" required
                                       placeholder="Lý do từ chối" aria-label="Lý do từ chối">
                                <button class="action-hide" name="action" value="reject">Từ chối</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$products): ?>
                <tr><td colspan="6">Không tìm thấy sản phẩm.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?= pager($hasNext) ?>

</section>

<section class="manage-panel" id="product-form">

    <h2><?= $edit['id'] ? 'Chỉnh sửa sản phẩm' : 'Thêm sản phẩm mới' ?></h2>

    <?php if (!$isAdmin && setting('moderate_products', '1') === '1'): ?>
        <p class="detail-note">
            Sản phẩm mới, hoặc sản phẩm đổi tên, mô tả, ảnh, danh mục
            sẽ chờ quản trị viên duyệt trước khi hiển thị.
        </p>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
        <input type="hidden" name="stock_old" value="<?= (int) $edit['stock'] ?>">
        <textarea name="variants_old" hidden><?= e($variantValue) ?></textarea>

        <div class="manage-form-grid">

            <div class="form-group">
                <label for="sku">Mã sản phẩm (SKU)</label>
                <input name="sku" id="sku" maxlength="50" placeholder="SP013"
                       value="<?= e($edit['sku']) ?>" required>
            </div>

            <div class="form-group">
                <label for="name">Tên sản phẩm</label>
                <input name="name" id="name" maxlength="255"
                       value="<?= e($edit['name']) ?>" required>
            </div>

            <div class="form-group">
                <label for="category_id">Danh mục</label>
                <select name="category_id" id="category_id" required>
                    <option value="">Chọn danh mục</option>
                    <?php foreach (dbAll(
                        "SELECT c.*, p.name AS parent_name FROM categories c
                         LEFT JOIN categories p ON p.id = c.parent_id
                         ORDER BY COALESCE(p.name, c.name), c.parent_id IS NOT NULL, c.name"
                    ) as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"
                            <?= (int) $edit['category_id'] === (int) $c['id'] ? 'selected' : '' ?>>
                            <?= e(($c['parent_name'] ? $c['parent_name'] . ' › ' : '') . $c['name']) ?>
                            <?= $c['status'] ? '' : '(đang ẩn)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($isAdmin && !$edit['id']): ?>
                <div class="form-group">
                    <label for="seller_id">Người bán</label>
                    <select name="seller_id" id="seller_id">
                        <option value="0">Sản phẩm hệ thống</option>
                        <?php foreach (dbAll(
                            "SELECT u.id, COALESCE(s.name, u.fullname) AS name
                             FROM users u LEFT JOIN shops s ON s.seller_id = u.id
                             WHERE u.role = 'seller' AND u.status = 1 ORDER BY name"
                        ) as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="price">Giá bán (VNĐ)</label>
                <input type="number" name="price" id="price" min="0" max="1000000000"
                       value="<?= e($edit['price']) ?>" required>
            </div>

            <div class="form-group">
                <label for="old_price">Giá cũ (nếu có)</label>
                <input type="number" name="old_price" id="old_price" min="0"
                       value="<?= e($edit['old_price']) ?>">
            </div>

            <div class="form-group">
                <label for="stock">Số lượng tồn kho</label>
                <input type="number" name="stock" id="stock" min="0"
                       value="<?= (int) $edit['stock'] ?>" required
                       <?= $variantValue !== '' ? 'readonly' : '' ?>>
                <small>Có phân loại thì tồn kho tự tính theo từng phân loại.</small>
            </div>

            <div class="form-group">
                <label for="status">Trạng thái</label>
                <select name="status" id="status">
                    <option value="1">Đang bán</option>
                    <option value="0" <?= $edit['status'] ? '' : 'selected' ?>>Đang ẩn</option>
                </select>
            </div>

            <?php if ($isAdmin): ?>
                <div class="form-group">
                    <label for="featured">Sản phẩm nổi bật</label>
                    <select name="featured" id="featured">
                        <option value="0">Không</option>
                        <option value="1" <?= $edit['featured'] ? 'selected' : '' ?>>Có</option>
                    </select>
                </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="productImageInput">Hình ảnh</label>
                <input type="file" name="image" id="productImageInput"
                       accept="image/jpeg,image/png,image/webp">
                <small>JPG, PNG, WEBP. Tối đa 5 MB.</small>
                <?php $oldImage = productImage($edit['image']); ?>
                <img id="imagePreview" class="upload-preview" alt="Ảnh sản phẩm"
                    <?= $oldImage ? 'src="' . e($oldImage) . '"' : 'hidden' ?>>
            </div>

            <div class="form-group">
                <label for="variants">Phân loại màu sắc, kích thước (nếu có)</label>
                <textarea name="variants" id="variants" rows="4"
                          placeholder="Đỏ - M | 10&#10;Đỏ - L | 5"><?= e($variantValue) ?></textarea>
                <small>Mỗi dòng một phân loại: tên | số lượng.</small>
            </div>

            <div class="form-group full-width">
                <label for="description">Mô tả sản phẩm</label>
                <textarea name="description" id="description"
                          rows="5"><?= e($edit['description']) ?></textarea>
            </div>

        </div>

        <button class="btn btn-primary" name="action" value="save">Lưu sản phẩm</button>

        <?php if ($edit['id']): ?>
            <a class="btn btn-outline" href="<?= url('frontend/products/quanlysanpham.php') ?>">Hủy chỉnh sửa</a>
        <?php endif; ?>

    </form>

</section>

<?php pageEnd(); ?>
