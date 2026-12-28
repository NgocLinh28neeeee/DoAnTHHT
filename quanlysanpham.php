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
    "SELECT p.id, p.name, p.sku, p.image, COALESCE(v.id, 0) AS variant_id,
            v.name AS variant_name, COALESCE(v.stock, p.stock) AS stock
     FROM products p LEFT JOIN product_variants v ON v.product_id = p.id
     WHERE p.seller_id = ?"
        . ($filter === 'in' ? ' AND COALESCE(v.stock, p.stock) > 5' : '')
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

// So dong cua tung nhom
$stockCounts = dbRow(
    "SELECT COUNT(*) AS c_, COALESCE(SUM(COALESCE(v.stock, p.stock) > 5), 0) AS c_in,
            COALESCE(SUM(COALESCE(v.stock, p.stock) BETWEEN 1 AND 5), 0) AS c_low,
            COALESCE(SUM(COALESCE(v.stock, p.stock) = 0), 0) AS c_out
     FROM products p LEFT JOIN product_variants v ON v.product_id = p.id
     WHERE p.seller_id = ?",
    [$sellerId]
);

pageStart('Tồn kho', 'Sắp hết hàng là còn từ 1 đến 5 sản phẩm.');
?>

<nav class="stock-cards" aria-label="Lọc tồn kho">
    <?php foreach ([
        '' => ['Tất cả', 'fa-boxes-stacked'], 'in' => ['Còn hàng', 'fa-circle-check'],
        'low' => ['Sắp hết hàng', 'fa-hourglass-half'], 'out' => ['Hết hàng', 'fa-circle-xmark']
    ] as $k => [$label, $icon]): ?>
        <a href="?trang=tonkho&amp;filter=<?= $k ?>" class="<?= $filter === $k ? 'is-on' : '' ?>">
            <i class="fa-solid <?= $icon ?>"></i>
            <span><?= $label ?></span>
            <strong><?= (int) $stockCounts['c_' . $k] ?></strong>
        </a>
    <?php endforeach; ?>
</nav>

<section class="manage-panel">
    <div class="table-wrap">
        <table class="manage-table">
            <thead><tr><th>Sản phẩm</th><th>Phân loại</th><th>Tồn kho</th><th>Nhập thêm hoặc trừ bớt</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><div class="table-product">
                        <?php if ($image = productImage($r['image'])): ?>
                            <img src="<?= e($image) ?>" alt="">
                        <?php else: ?>
                            <span class="no-photo"><i class="fa-regular fa-image"></i></span>
                        <?php endif; ?>
                        <div><strong><?= e($r['name']) ?></strong><small><?= e($r['sku']) ?></small></div>
                    </div></td>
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
                    <td><?= e(date('d/m/Y H:i', strtotime($l['created_at']))) ?></td>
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

// Moi dong: "Do - M | 10" hoac them gia rieng "Do - M | 10 | 150000".
// Tra ve: ten => [so luong, gia rieng hoac null]
function parseVariants($text)
{
    $result = [];

    foreach (preg_split('/\R/', $text) as $line) {

        if (trim($line) === '') {
            continue;
        }

        $parts = array_map('trim', explode('|', $line));

        if (count($parts) < 2 || count($parts) > 3 || $parts[0] === '' ||
            mb_strlen($parts[0]) > 100 || !ctype_digit($parts[1]) ||
            (int) $parts[1] > 1000000) {

            throw new DomainException(
                'Phân loại phải viết theo mẫu: Đỏ - M | 10 | 150000'
            );
        }

        if (isset($result[$parts[0]])) {
            throw new DomainException('Phân loại bị trùng: ' . $parts[0]);
        }

        $own = $parts[2] ?? '';

        if ($own !== '' && (!ctype_digit($own) || strlen($own) > 10 ||
            (int) $own < 1 || (int) $own > 1000000000)) {
            throw new DomainException(
                'Giá của phân loại ' . $parts[0] . ' phải từ 1 đến 1 tỷ đồng.'
            );
        }

        $result[$parts[0]] = [(int) $parts[1], $own === '' ? null : (int) $own];
    }

    if (count($result) > 50) {
        throw new DomainException('Mỗi sản phẩm tối đa 50 phân loại.');
    }

    return $result;
}

// "Be - M" -> "Be"
function variantColor($name)
{
    return trim(explode(' - ', (string) $name, 2)[0]);
}

// Ma tiep theo: SP013 -> SP014. Goi ben trong giao dich.
function nextSku()
{
    // Hai nguoi them san pham cung luc thi lan luot tung nguoi,
    // khoa tu mo khi trang chay xong
    dbVal("SELECT GET_LOCK('qlbanhang_sku', 10)");

    $last = (int) dbVal(
        "SELECT MAX(CAST(SUBSTRING(sku, 3) AS UNSIGNED)) FROM products
         WHERE sku REGEXP '^SP[0-9]{1,9}$' FOR UPDATE"
    );

    return sprintf('SP%03d', $last + 1);
}

function variantText($productId)
{
    return implode("\n", array_map(function ($v) {
        return $v['name'] . ' | ' . $v['stock']
            . ($v['price'] === null ? '' : ' | ' . $v['price']);
    }, variantsOf($productId)));
}

// Tach $_FILES['gallery'] nhieu file thanh tung file
function uploadedFiles($name)
{
    $files = [];

    foreach ((array) ($_FILES[$name]['name'] ?? []) as $key => $fileName) {

        $file = ['name' => $fileName];

        foreach (['type', 'tmp_name', 'error', 'size'] as $field) {
            $file[$field] = $_FILES[$name][$field][$key] ?? null;
        }

        if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
            $files[$key] = $file;
        }
    }

    return $files;
}

// Luu anh tai len. Neu trong thu muc images da co dung anh nay
// (giong het noi dung) thi dung lai, khong tao them ban sao.
// $created: ghi lai cac file moi tao, de xoa neu luu that bai
function savePhoto($file, array &$created)
{
    $temp = $file['tmp_name'] ?? null;

    if (($file['error'] ?? null) === UPLOAD_ERR_OK &&
        is_string($temp) && is_uploaded_file($temp)) {

        $folder = ROOT . '/frontend/images/';
        $size = filesize($temp);
        $hash = md5_file($temp);
        $same = [];

        foreach (scandir($folder) ?: [] as $name) {
            if (preg_match('/\.(jpe?g|png|webp)$/i', $name) &&
                is_file($folder . $name) && filesize($folder . $name) === $size &&
                md5_file($folder . $name) === $hash) {
                $same[] = $name;
            }
        }

        // Uu tien anh website da luu truoc do (ten bat dau bang product_)
        foreach ($same as $name) {
            if (strpos($name, 'product_') === 0) {
                return $name;
            }
        }

        if ($same) {
            return $same[0];
        }
    }

    $name = uploadProductImage($file);

    if ($name) {
        $created[] = $name;
    }

    return $name;
}

$newImage = null;
$newFiles = [];    // Cac file anh moi tao, de xoa neu luu that bai

handlePost(function ($action) use ($user, $userId, $isAdmin, &$newImage, &$newFiles) {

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

        foreach (['cart_items', 'favorites', 'product_variants',
            'product_images', 'stock_logs'] as $table) {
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

    // Form khong con o nhap ma: san pham cu giu ma, san pham moi tu sinh
    $sku = strtoupper(postText('sku')) ?: ($product['sku'] ?? nextSku());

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

    // Gia chung luon la gia thap nhat, de trang chu va o loc gia hien dung.
    // Phan loai de trong gia thi giu nguyen gia chung nguoi ban vua nhap
    $variants = parseVariants((string) ($_POST['variants'] ?? ''));

    if ($variants) {

        $lowest = min(array_map(function ($v) use ($price) {
            return $v[1] ?? $price;
        }, $variants));

        if ($lowest !== $price) {

            foreach ($variants as &$v) {
                $v[1] = $v[1] ?? $price;
            }

            unset($v);

            $price = $lowest;
        }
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

    $brand = preg_replace('/\s+/u', ' ', postText('brand'));
    $condition = postText('item_condition') === 'used' ? 'used' : 'new';

    if (mb_strlen($brand) > 80) {
        throw new DomainException('Thương hiệu tối đa 80 ký tự.');
    }

    $newImage = savePhoto($_FILES['image'] ?? null, $newFiles);

    // ---- Anh phu va anh rieng cua tung phan loai ----

    $galleryFiles = uploadedFiles('gallery');
    $removeImages = array_map('intval', (array) ($_POST['remove_image'] ?? []));

    $kept = $id > 0 ? count(array_diff(array_map('intval', array_column(dbAll(
        "SELECT id FROM product_images WHERE product_id = ?", [$id]
    ), 'id')), $removeImages)) : 0;

    if ($kept + count($galleryFiles) > 8) {
        throw new DomainException('Mỗi sản phẩm tối đa 8 ảnh phụ.');
    }

    $galleryImages = [];

    foreach ($galleryFiles as $file) {
        $galleryImages[] = savePhoto($file, $newFiles);
    }

    // Anh theo mau: ten mau => ten file, dung chung cho moi size cua mau do
    $variantImages = [];

    foreach (uploadedFiles('color_image') as $n => $file) {

        $color = $_POST['color_name'][$n] ?? '';

        if (is_string($color) && trim($color) !== '') {
            $variantImages[trim($color)] = savePhoto($file, $newFiles);
        }
    }


    $image = $newImage ?? ($product['image'] ?? null);

    // Seller doi noi dung thi phai duyet lai; khong nhan trang thai duyet tu form
    $approval = $product['approval'] ?? 'approved';

    $changed = !$product || $newImage || $galleryImages || $variantImages
        || $product['name'] !== $name
        || (string) $product['description'] !== $description
        || (int) $product['category_id'] !== $categoryId
        || (string) $product['brand'] !== $brand
        || $product['item_condition'] !== $condition;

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
                brand = ?, item_condition = ?, status = ?, approval = ?,
                approval_note = IF(? = 'rejected', approval_note, NULL)
             WHERE id = ?",
            [
                $categoryId, $sku, $name, $price, $oldPrice, $image,
                $description, $featured, $brand ?: null, $condition,
                $status, $approval, $approval, $id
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
                 image, description, featured, brand, item_condition, status, approval)
             VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?)",
            [
                $categoryId, $sellerId ?: null, $sku, $name, $price, $oldPrice,
                $image, $description, $featured, $brand ?: null, $condition,
                $status, $approval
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

        foreach ($variants as $variantName => [$quantity, $ownPrice]) {

            if (isset($byName[$variantName])) {

                changeStock(
                    $id,
                    $byName[$variantName]['id'],
                    $quantity - ($before[$variantName][0]
                        ?? (int) $byName[$variantName]['stock']),
                    'Cập nhật sản phẩm'
                );

                dbRun(
                    "UPDATE product_variants SET price = ? WHERE id = ? AND product_id = ?",
                    [$ownPrice, (int) $byName[$variantName]['id'], $id]
                );

            } else {

                dbRun(
                    "INSERT INTO product_variants (product_id, name, price) VALUES (?, ?, ?)",
                    [$id, (string) $variantName, $ownPrice]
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

    // ---- Luu anh phu, anh phan loai ----

    foreach ($removeImages as $imageId) {
        dbRun(
            "DELETE FROM product_images WHERE id = ? AND product_id = ?",
            [$imageId, $id]
        );
    }

    foreach ($galleryImages as $file) {
        dbRun(
            "INSERT INTO product_images (product_id, image) VALUES (?, ?)",
            [$id, $file]
        );
    }

    // Gan anh cho cac phan loai cua san pham nay. Size moi them
    // ma chua co anh thi lay anh san co cua cung mau
    $saved = variantsOf($id);
    $colorPhotos = [];

    foreach ($saved as $v) {
        if ($v['image'] && !isset($colorPhotos[variantColor($v['name'])])) {
            $colorPhotos[variantColor($v['name'])] = $v['image'];
        }
    }

    foreach ($saved as $v) {

        $color = variantColor($v['name']);
        $photo = $variantImages[$color] ?? ($v['image'] ?: ($colorPhotos[$color] ?? null));

        if ($photo !== $v['image']) {
            dbRun(
                "UPDATE product_variants SET image = ? WHERE id = ? AND product_id = ?",
                [$photo, (int) $v['id'], $id]
            );
        }
    }

    audit($product ? 'product_update' : 'product_create',
        'product#' . $id, $sku . ' ' . $name);

    $newFiles = [];

    return $approval === 'pending'
        ? 'Đã lưu sản phẩm ' . $sku . '. Đang chờ quản trị viên duyệt.'
        : 'Đã lưu sản phẩm ' . $sku . '.';

}, function () use (&$newFiles) {

    // Luu that bai thi xoa cac anh vua tai len
    foreach (array_filter($newFiles) as $file) {
        if (is_file(ROOT . '/frontend/images/' . $file)) {
            unlink(ROOT . '/frontend/images/' . $file);
        }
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
    'featured' => 0, 'status' => 1, 'brand' => '', 'item_condition' => 'new', 'approval' => 'approved', 'approval_note' => null
];

if (getInt('edit') > 0) {

    $edit = managedProduct(getInt('edit'), $isAdmin, $userId);

    if (!$edit) {
        abortPage(404, 'Không tìm thấy sản phẩm bạn được phép chỉnh sửa.');
    }
}

$variantValue = $edit['id'] ? variantText($edit['id']) : '';

// Cac tab cua bang: khoa trong dia chi => [ten, dieu kien]
$views = [
    '' => ['Tất cả', '1'],
    'approved' => ['Đang bán', "p.approval = 'approved' AND p.status = 1"],
    'pending' => ['Chờ duyệt', "p.approval = 'pending'"],
    'rejected' => ['Bị từ chối', "p.approval = 'rejected'"],
    'hidden' => ['Đang ẩn', "p.approval = 'approved' AND p.status = 0"],
    'out' => ['Hết hàng', 'p.stock = 0']
];

$view = isset($views[getStr('approval')]) ? getStr('approval') : '';
$sellerFilter = $isAdmin ? getInt('seller') : 0;
$keyword = '%' . getStr('q') . '%';

[$products, $hasNext] = paginate(
    "SELECT p.*, c.name AS category_name, s.name AS shop_name
     FROM products p
     JOIN categories c ON c.id = p.category_id
     LEFT JOIN shops s ON s.seller_id = p.seller_id
     WHERE (? = 1 OR p.seller_id = ?) AND (? = 0 OR p.seller_id = ?)
     AND (p.name LIKE ? OR p.sku LIKE ?) AND {$views[$view][1]}
     ORDER BY p.approval = 'pending' DESC, p.id DESC",
    [
        $isAdmin ? 1 : 0, $userId, $sellerFilter, $sellerFilter,
        $keyword, $keyword
    ]
);

// Dem so san pham cua tung tab
$counts = dbRow(
    'SELECT ' . implode(', ', array_map(function ($key, $v) {
        return "COALESCE(SUM({$v[1]}), 0) AS c_$key";
    }, array_keys($views), $views)) . "
     FROM products p WHERE (? = 1 OR p.seller_id = ?)
     AND (? = 0 OR p.seller_id = ?)",
    [$isAdmin ? 1 : 0, $userId, $sellerFilter, $sellerFilter]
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
        ['', 'Tổng sản phẩm', 'fa-boxes-stacked'], ['approved', 'Đang bán', 'fa-store'],
        ['out', 'Hết hàng', 'fa-box-open'], ['pending', 'Chờ duyệt', 'fa-clipboard-check']
    ] as [$key, $label, $icon]): ?>
        <div><i class="fa-solid <?= $icon ?>"></i><span><?= $label ?></span>
            <strong><?= (int) $counts['c_' . $key] ?></strong></div>
    <?php endforeach; ?>
</div>

<section class="manage-panel">

    <h2>Danh sách sản phẩm</h2>

    <div class="table-tools">

        <nav class="table-tabs" aria-label="Lọc sản phẩm">
            <?php foreach ($views as $key => [$label]): ?>
                <a href="?<?= e(http_build_query(array_filter([
                    'approval' => $key, 'q' => getStr('q'), 'seller' => $sellerFilter
                ]))) ?>" class="<?= $view === $key ? 'is-on' : '' ?>">
                    <?= $label ?> <b><?= (int) $counts['c_' . $key] ?></b></a>
            <?php endforeach; ?>
        </nav>

        <form method="GET" class="table-find">
            <?php if ($sellerFilter): ?>
                <input type="hidden" name="seller" value="<?= $sellerFilter ?>">
            <?php endif; ?>
            <?php if ($view !== ''): ?>
                <input type="hidden" name="approval" value="<?= $view ?>">
            <?php endif; ?>
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" name="q" value="<?= e(getStr('q')) ?>"
                   placeholder="Tìm tên hoặc mã sản phẩm" aria-label="Tìm sản phẩm">
        </form>

    </div>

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
                        <?php if ($image): ?>
                            <img src="<?= e($image) ?>" alt="">
                        <?php else: ?>
                            <span class="no-photo" title="Chưa có ảnh"><i class="fa-regular fa-image"></i></span>
                        <?php endif; ?>
                        <div>
                            <strong><?= e($p['name']) ?></strong>
                            <small><?= e($p['sku']) ?></small>
                            <?php if ($isAdmin): ?>
                                <small><?= e($p['shop_name'] ?? 'Hệ thống') ?></small>
                            <?php endif; ?>
                        </div>
                    </div></td>
                    <td><?= e($p['category_name']) ?></td>
                    <td class="table-price"><?= money($p['price']) ?>
                        <?php if ($p['old_price'] > $p['price']): ?>
                            <del><?= money($p['old_price']) ?></del>
                        <?php endif; ?></td>
                    <td><span class="<?= $p['stock'] < 1 ? 'stock-out' : ($p['stock'] <= 5 ? 'stock-low' : '') ?>"><?= (int) $p['stock'] ?></span></td>
                    <td>
                        <!-- Moi san pham chi mot trang thai: chua duyet thi chua ban duoc -->
                        <?php if ($p['approval'] === 'pending'): ?>
                            <span class="status-tag status-pending">Chờ duyệt</span>
                        <?php elseif ($p['approval'] === 'rejected'): ?>
                            <?= tag('Bị từ chối', false) ?>
                            <small class="table-note"><?= e($p['approval_note']) ?></small>
                        <?php elseif ($p['status']): ?>
                            <?= tag('Đang bán', true) ?>
                        <?php else: ?>
                            <span class="status-tag status-off">Đang ẩn</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="POST" class="table-actions row-actions">

                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">

                            <?php if ($isAdmin && $p['approval'] !== 'approved'): ?>
                                <button class="action-main" name="action" value="approve">Duyệt</button>
                            <?php endif; ?>

                            <?php if ($isAdmin && $p['approval'] === 'pending'): ?>
                                <button type="button" class="action-hide"
                                        data-reject="<?= (int) $p['id'] ?>"
                                        data-name="<?= e($p['name']) ?>">Từ chối</button>
                            <?php endif; ?>

                            <a class="action-icon is-edit" title="Sửa" aria-label="Sửa"
                               href="?edit=<?= (int) $p['id'] ?>#product-form"><i class="fa-solid fa-pen"></i></a>

                            <?php if ($p['approval'] === 'approved'): ?>
                                <?php $label = $p['status'] ? 'Ẩn' : 'Hiện'; ?>
                                <button class="action-icon is-view" name="action" value="toggle"
                                        title="<?= $label ?>" aria-label="<?= $label ?>">
                                    <i class="fa-solid <?= $p['status'] ? 'fa-eye' : 'fa-eye-slash' ?>"></i></button>
                            <?php endif; ?>

                            <button class="action-icon is-delete" name="action" value="delete"
                                    title="Xóa" aria-label="Xóa"
                                    onclick="return confirm('Xóa hẳn sản phẩm này?')"><i class="fa-solid fa-trash"></i></button>

                        </form>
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

<?php if ($isAdmin): ?>

    <!-- BANG NHAP LY DO TU CHOI, DUNG CHUNG CHO MOI SAN PHAM -->

    <dialog class="voucher-dialog reject-dialog" id="rejectDialog" aria-labelledby="rejectTitle">

        <form method="POST">

            <?= csrfField() ?>
            <input type="hidden" name="id" value="">

            <h2 id="rejectTitle">Từ chối sản phẩm</h2>

            <p id="rejectName"></p>

            <div class="form-group">
                <label for="rejectNote">Lý do từ chối</label>
                <textarea name="approval_note" id="rejectNote" rows="3"
                          maxlength="500" required></textarea>
                <small>Người bán sẽ thấy lý do này để sửa lại.</small>
            </div>

            <div class="voucher-buttons">
                <button type="button" class="btn btn-outline" id="rejectBack">Trở lại</button>
                <button class="btn btn-primary" name="action" value="reject">Từ chối</button>
            </div>

        </form>

    </dialog>

    <script>
    (function () {

        const dialog = document.getElementById('rejectDialog');
        const form = dialog.querySelector('form');

        document.querySelectorAll('[data-reject]').forEach(function (button) {
            button.addEventListener('click', function () {
                form.reset();
                form.elements.id.value = button.dataset.reject;
                document.getElementById('rejectName').textContent = button.dataset.name;
                dialog.showModal();
                form.elements.approval_note.focus();
            });
        });

        document.getElementById('rejectBack').addEventListener('click', function () {
            dialog.close();
        });

    })();
    </script>

<?php endif; ?>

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
                <input id="sku" readonly style="background: var(--tile); color: var(--muted)"
                       value="<?= $edit['id'] ? e($edit['sku']) : 'Tự động tạo khi lưu' ?>">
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
                <small id="priceNote" hidden>Phân loại nào cũng có giá riêng nên ô này tự lấy giá thấp nhất.</small>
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
                <label for="brand">Thương hiệu (nếu có)</label>
                <input name="brand" id="brand" maxlength="80" list="brandList"
                       value="<?= e($edit['brand']) ?>">
                <datalist id="brandList">
                    <?php foreach (dbAll(
                        "SELECT DISTINCT brand FROM products
                         WHERE brand IS NOT NULL ORDER BY brand LIMIT 200"
                    ) as $b): ?>
                        <option value="<?= e($b['brand']) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div class="form-group">
                <label for="item_condition">Tình trạng hàng</label>
                <select name="item_condition" id="item_condition">
                    <option value="new">Mới</option>
                    <option value="used" <?= $edit['item_condition'] === 'used' ? 'selected' : '' ?>>Đã sử dụng</option>
                </select>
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

            <div style="grid-column-start: 1">

            <div class="form-group">
                <label for="productImageInput">Hình ảnh</label>
                <input type="file" name="image" id="productImageInput"
                       accept="image/jpeg,image/png,image/webp">
                <small>JPG, PNG, WEBP. Tối đa 5 MB.</small>
                <?php $oldImage = productImage($edit['image']); ?>
                <img id="imagePreview" class="upload-preview" alt="Ảnh sản phẩm"
                    <?= $oldImage ? 'src="' . e($oldImage) . '"' : 'hidden' ?>>
            </div>

            <!-- ANH PHU: hien thanh day anh nho o trang chi tiet -->

            <div class="form-group">
                <label for="gallery">Ảnh phụ (tối đa 8 ảnh)</label>
                <input type="file" name="gallery[]" id="gallery" multiple
                       accept="image/jpeg,image/png,image/webp">
                <small>Giữ Ctrl để chọn nhiều ảnh cùng lúc.</small>

                <?php $extraImages = $edit['id'] ? dbAll(
                    "SELECT id, image FROM product_images WHERE product_id = ? ORDER BY id",
                    [(int) $edit['id']]
                ) : []; ?>

                <?php if ($extraImages): ?>
                    <div class="image-picks">
                        <?php foreach ($extraImages as $x): ?>
                            <label>
                                <img src="<?= e(productImage($x['image']) ?? '') ?>" alt="Ảnh phụ">
                                <span><input type="checkbox" name="remove_image[]"
                                             value="<?= (int) $x['id'] ?>"> Xóa</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            </div>

            <div class="form-group">
                <label for="sizeKind">Phân loại: màu, size, dung lượng... (nếu có)</label>

                <!-- CHON MAU VA SIZE, danh sach da them hien thanh bang ben duoi.
                     O chu #variants duoc an di, chi dung de gui danh sach ve may chu -->

                <div class="size-pick" id="sizePick" hidden>

                    <div class="size-row">
                        <select id="sizeKind" aria-label="Kiểu phân loại">
                            <option value="">Chỉ có màu</option>
                            <option value="S,M,L,XL,XXL,Freesize" data-kind="ao">Size quần áo</option>
                            <option value="35,36,37,38,39,40,41,42,43,44" data-kind="giay">Size giày dép</option>
                            <option value="64GB,128GB,256GB,512GB,1TB" data-kind="gb">Dung lượng</option>
                            <option value="30ml,50ml,100ml,200ml,500ml" data-kind="ml">Dung tích</option>
                            <option value="khac">Loại khác, tự nhập</option>
                        </select>
                        <input id="sizeColor" maxlength="150" aria-label="Màu"
                               placeholder="Màu, ví dụ: Trắng, Be">
                    </div>

                    <div class="size-list" id="sizeList" role="group" aria-label="Chọn loại"></div>

                    <div class="size-row" id="customRow" hidden>
                        <input id="sizeCustom" maxlength="300" aria-label="Tên các loại"
                               placeholder="Ví dụ: Hộp 10 cái, Hộp 20 cái">
                    </div>

                    <div class="size-row">
                        <label for="sizeStock">Số lượng mỗi loại</label>
                        <input type="number" id="sizeStock" min="0" max="100000" value="10">
                        <label for="sizePrice">Giá riêng</label>
                        <input type="number" id="sizePrice" min="1" max="1000000000" placeholder="Nếu có">
                        <button type="button" class="action-main" id="sizeAdd">Thêm phân loại</button>
                    </div>

                    <small id="sizeNote" role="status"></small>

                </div>

                <!-- Bam nut nay thi danh sach va anh theo mau moi hien ra -->

                <button type="button" class="action-main size-open" id="sizeOpen"
                        aria-expanded="false" hidden></button>

                <!-- ANH THEO MAU: moi mau mot anh, dung chung cho moi size -->

                <?php
                $colorPhotos = [];

                foreach ($edit['id'] ? variantsOf($edit['id']) : [] as $v) {
                    if (empty($colorPhotos[variantColor($v['name'])])) {
                        $colorPhotos[variantColor($v['name'])] = productImage($v['image']);
                    }
                }
                ?>

                <div class="size-photos" id="colorPhotos" hidden
                     data-photos="<?= e(json_encode((object) $colorPhotos, JSON_UNESCAPED_UNICODE)) ?>">
                    <strong class="field-title">Ảnh theo màu</strong>
                    <small>Mỗi màu chỉ cần chọn một ảnh, tất cả các size của màu đó dùng chung.</small>
                    <div id="colorRows"></div>
                </div>

                <div class="size-table" id="sizeTable" hidden></div>

                <textarea name="variants" id="variants" rows="7"
                          placeholder="Đỏ - M | 10&#10;Đỏ - L | 5 | 150000"><?= e($variantValue) ?></textarea>
                <small id="variantsHint">Mỗi dòng một phân loại: tên | số lượng | giá riêng (nếu có).</small>
            </div>

            <div class="form-group full-width">
                <label for="description">Mô tả sản phẩm</label>
                <textarea name="description" id="description"
                          rows="10"><?= e($edit['description']) ?></textarea>
                <button type="button" class="action-main" id="descriptionHelp" hidden>Điền mẫu mô tả</button>
                <small>Mẫu có sẵn các ý chính. Bạn thay chỗ trong dấu ngoặc vuông bằng thông tin của sản phẩm.</small>
            </div>

        </div>

        <button class="btn btn-primary" name="action" value="save">Lưu sản phẩm</button>

        <?php if ($edit['id']): ?>
            <a class="btn btn-outline" href="<?= url('frontend/products/quanlysanpham.php') ?>">Hủy chỉnh sửa</a>
        <?php endif; ?>

    </form>

    <style>
    .size-pick { display: grid; gap: 12px; margin-bottom: 12px; padding: 14px; border-radius: 14px; background: var(--lilac-light); }
    .size-pick[hidden] { display: none; }
    .size-row[hidden] { display: none !important; }
    .size-row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
    .form-group .size-row > * { width: auto; margin: 0; }
    .form-group .size-row > :is(select, #sizeColor, #sizeCustom) { flex: 1 1 170px; min-width: 0; }
    .form-group .size-row #sizeStock { flex: 0 0 96px; min-width: 0; }
    .form-group .size-row #sizePrice { flex: 0 1 140px; min-width: 110px; }
    .size-list { display: flex; flex-wrap: wrap; gap: 8px; }
    .size-list:empty { display: none; }
    .size-list label { display: block; margin: 0; cursor: pointer; }
    .size-list input { position: absolute; width: 1px; height: 1px; opacity: 0; }
    .size-list span { display: grid; place-items: center; min-width: 48px; height: 40px; padding: 0 13px; border: 1.5px solid #D5CDEE; border-radius: 10px; background: white; font-weight: 600; }
    .size-list input:checked + span { border-color: #5B43B8; background: #5B43B8; color: white; }
    .size-list input:focus-visible + span { outline: 3px solid #B9A8F0; outline-offset: 2px; }
    #sizeNote:empty { display: none; }
    .size-open { margin-bottom: 12px; }
    .size-open[hidden], #colorPhotos[hidden] { display: none; }
    #colorRows { margin-top: 10px; }
    .size-photos { margin: 4px 0 18px; }
    .color-row { display: grid; grid-template-columns: 48px minmax(70px, 27%) minmax(0, 1fr); align-items: center; gap: 12px; margin-bottom: 10px; }
    .color-row img, .color-row .no-photo { width: 48px; height: 48px; border-radius: 10px; object-fit: cover; }
    .color-row b { font-weight: 600; overflow-wrap: anywhere; }
    .form-group .color-row input { margin: 0; min-width: 0; }
    .size-table { border: 1px solid var(--border); border-radius: 14px; overflow: hidden; }
    .size-table[hidden] { display: none; }
    .size-table > p { padding: 16px; color: var(--muted); font-size: 14px; }
    .size-table > div { display: grid; grid-template-columns: minmax(0, 1fr) 84px 132px 36px; align-items: center; gap: 10px; padding: 8px 12px 8px 16px; }
    .size-table > div + div { border-top: 1px solid var(--border); }
    .size-table > .size-head { padding-block: 10px; background: #F6F7FA; color: var(--muted); font-size: 13px; }
    .size-table b { font-weight: 600; overflow-wrap: anywhere; }
    .form-group .size-table input { height: 40px; min-height: 0; margin: 0; padding: 6px 12px; }
    @media (max-width: 600px) {
        .size-table > div { grid-template-columns: 84px minmax(0, 1fr) 36px; }
        .size-table > div > :first-child { grid-column: 1 / 3; }
        .size-table > div > :last-child { grid-area: 1 / 3; }
        .size-table > div > :nth-child(3) { grid-column: 2 / 4; }
    }
    #descriptionHelp { margin-top: 10px; }
    </style>

    <script>
    // Chon nhanh mau, size va dien mau mo ta
    (function () {

        const el = function (id) { return document.getElementById(id); };
        const box = el('variants');

        el('sizePick').hidden = false;
        el('variantsHint').hidden = true;
        box.hidden = true;
        box.style.display = 'none';
        el('descriptionHelp').hidden = false;

        function showSizes() {

            el('sizeList').replaceChildren();

            const custom = el('sizeKind').value === 'khac';

            el('customRow').hidden = !custom;
            el('sizeColor').placeholder = el('sizeKind').value
                ? 'Màu (nếu có), ví dụ: Trắng, Đen' : 'Màu, ví dụ: Trắng, Đen';

            if (custom) return;

            el('sizeKind').value.split(',').filter(Boolean).forEach(function (size) {

                const label = document.createElement('label');
                const input = document.createElement('input');
                const text = document.createElement('span');

                input.type = 'checkbox';
                input.value = size;
                text.textContent = size;
                label.append(input, text);
                el('sizeList').append(label);
            });
        }

        // Doan kieu phan loai theo ten san pham, roi toi danh muc
        const guesses = [
            [/giày|dép|sandal|sneaker|boot/i, 'giay'],
            [/tai nghe|loa|ốp|sạc|cáp|đồng hồ|túi|balo|ví |mũ|nón/i, ''],
            [/áo|quần|váy|đầm|hoodie|đồ bộ/i, 'ao'],
            [/điện thoại|iphone|ipad|laptop|máy tính bảng|ổ cứng|usb|thẻ nhớ/i, 'gb'],
            [/nước hoa|serum|toner|sữa rửa|sữa tắm|dầu gội|tinh dầu|kem chống/i, 'ml'],
            [/bình|ly |cốc/i, '']
        ];
        const byCategory = [[/thời trang|quần áo|^áo|^quần/i, 'ao'], [/giày/i, 'giay']];
        let picked = false;

        function guessKind() {

            if (picked) return;

            const form = box.form;
            const category = form.elements.category_id;
            const text = category && category.selectedOptions[0]
                ? category.selectedOptions[0].textContent.trim() : '';
            const name = (form.elements.name ? form.elements.name.value : '') + ' ';
            const found = guesses.find(function (g) { return g[0].test(name); }) ||
                byCategory.find(function (g) { return g[0].test(text); });
            const option = found && found[1]
                ? el('sizeKind').querySelector('[data-kind="' + found[1] + '"]') : null;
            const value = option ? option.value : '';

            if (el('sizeKind').value !== value) {
                el('sizeKind').value = value;
                showSizes();
            }
        }

        // Cac dong dang co trong o: ten => { stock: so luong, price: gia rieng }
        function readLines() {

            const lines = new Map();

            box.value.split('\n').forEach(function (line) {

                const parts = line.split('|').map(function (t) { return t.trim(); });

                if (parts[0]) {
                    lines.set(parts[0], { stock: parts[1] || '0', price: parts[2] || '' });
                }
            });

            return lines;
        }

        function writeLines(lines) {
            box.value = Array.from(lines, function (line) {
                return line[0] + ' | ' + line[1].stock +
                    (line[1].price ? ' | ' + line[1].price : '');
            }).join('\n');
        }

        // Phan loai nao cung co gia rieng thi Gia ban tu lay gia thap nhat.
        // Con o nao de trong thi o do ban theo Gia ban
        const mainPrice = el('price');

        function showMainPrice() {

            const prices = Array.from(readLines().values(), function (v) { return Number(v.price); });
            const auto = prices.length > 0 && prices.every(Boolean);

            if (auto) mainPrice.value = Math.min(...prices);

            mainPrice.readOnly = auto;
            el('priceNote').hidden = !auto;

            el('sizeTable').querySelectorAll('[data-price]').forEach(function (input) {
                input.placeholder = mainPrice.value
                    ? new Intl.NumberFormat('vi-VN').format(mainPrice.value) : 'Theo giá bán';
            });
        }

        mainPrice.addEventListener('input', showMainPrice);

        // Size, dung luong, dung tich: khong phai mau nen khong can anh rieng
        const plain = /^(\d{2}|XS|S|M|L|XL|XXL|XXXL|Freesize|\d+\s?(GB|TB|ml|l|g|kg))$/i;

        // Cac mau trong danh sach: "Be - M" -> "Be"; rieng "M" thi bo qua
        function colorNames(lines) {
            return Array.from(new Set(Array.from(lines.keys()).filter(function (name) {
                return !plain.test(name);
            }).map(function (name) {
                return name.split(' - ')[0].trim();
            })));
        }

        // Danh sach va anh theo mau: dong san, bam nut moi hien ra
        let open = false;

        function showParts() {

            const count = readLines().size;

            if (!count) open = false;

            el('sizeOpen').hidden = !count;
            el('sizeOpen').textContent = open
                ? 'Thu gọn' : (colorNames(readLines()).length
                    ? 'Xem danh sách và thêm ảnh (' : 'Xem danh sách (') + count + ')';
            el('sizeOpen').setAttribute('aria-expanded', open);
            el('sizeTable').hidden = !open;
            el('colorPhotos').hidden = !open || !colorNames(readLines()).length;
        }

        el('sizeOpen').addEventListener('click', function () {
            open = !open;
            showParts();
        });

        // Moi mau mot dong chon anh. Dong dang co thi giu nguyen,
        // de khong mat anh vua chon
        const photos = JSON.parse(el('colorPhotos').dataset.photos);
        const colorRows = new Map();
        let colorCount = 0;

        function showColors(lines) {

            const colors = new Set(colorNames(lines));

            colorRows.forEach(function (row, color) {
                if (!colors.has(color)) {
                    row.remove();
                    colorRows.delete(color);
                }
            });

            colors.forEach(function (color) {

                if (colorRows.has(color)) return;

                const row = document.createElement('div');
                const title = document.createElement('b');
                const name = document.createElement('input');
                const file = document.createElement('input');
                const n = colorCount++;
                let picture = document.createElement(photos[color] ? 'img' : 'span');

                if (photos[color]) {
                    picture.src = photos[color];
                    picture.alt = '';
                } else {
                    const icon = document.createElement('i');
                    picture.className = 'no-photo';
                    icon.className = 'fa-regular fa-image';
                    picture.append(icon);
                }

                title.textContent = color;
                name.type = 'hidden';
                name.name = 'color_name[' + n + ']';
                name.value = color;
                file.type = 'file';
                file.name = 'color_image[' + n + ']';
                file.accept = 'image/jpeg,image/png,image/webp';
                file.setAttribute('aria-label', 'Ảnh màu ' + color);

                // Xem truoc anh vua chon
                file.addEventListener('change', function () {

                    if (!file.files[0]) return;

                    const image = document.createElement('img');
                    image.src = URL.createObjectURL(file.files[0]);
                    image.alt = '';
                    picture.replaceWith(image);
                    picture = image;
                });

                row.className = 'color-row';
                row.append(picture, title, file, name);
                el('colorRows').append(row);
                colorRows.set(color, row);
            });
        }

        // Ve bang: ten phan loai, so luong sua duoc, nut xoa
        function showTable() {

            const table = el('sizeTable');
            const lines = readLines();

            table.replaceChildren();
            showParts();
            showColors(lines);

            const head = document.createElement('div');

            head.className = 'size-head';
            ['Phân loại', 'Số lượng', 'Giá (VNĐ)', ''].forEach(function (text) {
                const cell = document.createElement('span');
                cell.textContent = text;
                head.append(cell);
            });
            table.append(head);

            lines.forEach(function (value, name) {

                const row = document.createElement('div');
                const title = document.createElement('b');
                const input = document.createElement('input');
                const price = document.createElement('input');
                const remove = document.createElement('button');
                const icon = document.createElement('i');

                title.textContent = name;

                input.type = 'number';
                input.min = 0;
                input.max = 1000000;
                input.value = value.stock;
                input.setAttribute('aria-label', 'Số lượng ' + name);
                input.addEventListener('input', function () {
                    const now = readLines();
                    now.get(name).stock = String(Math.max(0, parseInt(input.value, 10) || 0));
                    writeLines(now);
                });

                price.type = 'number';
                price.value = value.price;
                price.dataset.price = '';
                price.setAttribute('aria-label', 'Giá ' + name);
                price.addEventListener('input', function () {
                    const now = readLines();
                    now.get(name).price = String(parseInt(price.value, 10) || '');
                    writeLines(now);
                    showMainPrice();
                });

                remove.type = 'button';
                remove.className = 'action-icon is-delete';
                remove.title = 'Xóa';
                remove.setAttribute('aria-label', 'Xóa ' + name);
                icon.className = 'fa-solid fa-trash';
                remove.append(icon);
                remove.addEventListener('click', function () {
                    const now = readLines();
                    now.delete(name);
                    writeLines(now);
                    showTable();
                });

                row.append(title, input, price, remove);
                table.append(row);
            });

            showMainPrice();
        }

        // Da chon ma chua bam Them
        let waiting = false;

        el('sizeKind').addEventListener('change', function () {
            picked = true;
            showSizes();
        });

        ['name', 'category_id'].forEach(function (field) {
            if (box.form.elements[field]) {
                box.form.elements[field].addEventListener('change', guessKind);
            }
        });

        el('sizePick').addEventListener('input', function () { waiting = true; });
        showSizes();
        guessKind();
        showTable();

        // Quen bam Them ma bam Luu luon: tu them giup
        box.form.addEventListener('submit', function () {
            if (waiting && (el('sizeColor').value.trim() ||
                (!readLines().size && (el('sizeList').querySelector(':checked') ||
                    (el('sizeKind').value === 'khac' && el('sizeCustom').value.trim()))))) {
                el('sizeAdd').click();
            }
        });

        el('sizeAdd').addEventListener('click', function () {

            // "Trang, Den" -> ["Trang", "Den"]; bo dau | va " - " vi dung de tach phan loai
            function words(id) {
                return el(id).value.replace(/\|/g, ' ').replace(/\s+-\s+/g, ' ').split(',')
                    .map(function (c) { return c.trim(); }).filter(Boolean);
            }

            const custom = el('sizeKind').value === 'khac';
            const sizes = custom ? words('sizeCustom')
                : Array.from(el('sizeList').querySelectorAll(':checked'),
                    function (i) { return i.value; });
            const colors = words('sizeColor');
            const stock = Math.max(0, parseInt(el('sizeStock').value, 10) || 0);
            const price = Math.max(0, parseInt(el('sizePrice').value, 10) || 0) || '';

            if (el('sizeKind').value && !sizes.length) {
                el('sizeNote').textContent = custom
                    ? 'Hãy nhập tên loại, ví dụ: Hộp 10 cái.' : 'Hãy bấm chọn ít nhất một ô ở trên.';
                return;
            }

            if (!sizes.length && !colors.length) {
                el('sizeNote').textContent = 'Hãy nhập ít nhất một màu.';
                return;
            }

            const lines = readLines();
            let count = 0;

            // Truoc chi co "S", gio them mau thanh "Be - S" thi bo dong "S" cu
            if (colors.length) {
                sizes.forEach(function (size) { lines.delete(size); });
            }

            (colors.length ? colors : ['']).forEach(function (color) {
                (sizes.length ? sizes : ['']).forEach(function (size) {

                    const name = [color, size].filter(Boolean).join(' - ');
                    const old = lines.get(name);

                    lines.set(name, {
                        stock: String(stock), price: String(price || (old ? old.price : ''))
                    });
                    count++;
                });
            });

            writeLines(lines);
            open = true;
            showTable();
            waiting = false;
            el('sizeColor').value = '';
            el('sizeCustom').value = '';
            el('sizePrice').value = '';

            el('sizeNote').textContent = 'Đã thêm ' + count + ' phân loại. ' + (colorNames(lines).length
                ? 'Kiểm tra số lượng, giá và chọn ảnh cho từng màu ở dưới.'
                : 'Loại nào khác giá thì nhập giá ở bảng dưới. '
                    + 'Nếu sản phẩm có nhiều màu, gõ tên màu rồi bấm Thêm phân loại lần nữa.');
        });

        // Mau mo ta, dung ten san pham, mau va size da nhap
        el('descriptionHelp').addEventListener('click', function () {

            const form = box.form;
            const name = form.elements.name ? form.elements.name.value.trim() : '';
            const brand = form.elements.brand ? form.elements.brand.value.trim() : '';
            const colors = new Set();
            const sizes = new Set();
            const isSize = /^(\d{2}|XS|S|M|L|XL|XXL|XXXL|Freesize)$/i;
            const isAmount = /^\d+\s?(GB|TB|ml|l|g|kg)$/i;

            readLines().forEach(function (stock, line) {

                const parts = line.split(' - ');

                if (parts.length > 1) {
                    colors.add(parts[0].trim());
                    sizes.add(parts.slice(1).join(' - ').trim());
                } else {
                    (isSize.test(line) || isAmount.test(line) ? sizes : colors).add(line);
                }
            });

            const all = Array.from(sizes);
            const wear = all.length > 0 && all.every(function (t) { return isSize.test(t); });
            const rows = [
                (name || '[Tên sản phẩm]') + ' [điểm nổi bật nhất của sản phẩm].', '',
                'THÔNG TIN SẢN PHẨM'
            ];

            if (brand) rows.push('- Thương hiệu: ' + brand);
            rows.push('- Chất liệu hoặc thành phần: [điền vào đây]');
            if (colors.size) rows.push('- Màu hoặc loại: ' + Array.from(colors).join(', '));
            if (all.length) rows.push((wear ? '- Kích thước: ' : '- Lựa chọn: ') + all.join(', '));

            if (wear) {

                rows.push('', 'HƯỚNG DẪN CHỌN SIZE');

                all.forEach(function (size) {
                    rows.push('- Size ' + size + ': [' + (/^\d+$/.test(size)
                        ? 'chiều dài bàn chân' : 'chiều cao, cân nặng phù hợp') + ']');
                });
            }

            rows.push('', 'SỬ DỤNG VÀ BẢO QUẢN', '- [Cách dùng]', '- [Cách vệ sinh hoặc cất giữ]');

            const area = el('description');

            area.value = (area.value.trim() ? area.value.trim() + '\n\n' : '') + rows.join('\n');
            area.focus();
        });

    })();
    </script>

</section>

<?php pageEnd(); ?>