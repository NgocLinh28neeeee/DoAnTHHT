
<?php

require_once __DIR__ . '/functions.php';

// ================================
// 1. KIEM TRA PHAN QUYEN
// ================================

$user = requireLogin();

if (!in_array($user['role'], ['admin', 'seller'], true)) {

    http_response_code(403);

    exit('Bạn không có quyền quản lý sản phẩm.');
}

$isAdmin = $user['role'] === 'admin' ? 1 : 0;
$userId = (int) $user['id'];

$pageTitle = 'Quản lý sản phẩm';

$error = '';
$success = getManagerFlash();

// Du lieu mac dinh cua form
$edit = [
    'id' => 0,
    'category_id' => '',
    'seller_id' => null,
    'sku' => '',
    'name' => '',
    'price' => '',
    'old_price' => '',
    'stock' => 0,
    'description' => '',
    'image' => '',
    'featured' => 0,
    'status' => 1
];

// Lay san pham theo ID va quyen
function getManagedProduct($id, $isAdmin, $userId)
{
    global $conn;

    $stmt = $conn->prepare(
        "SELECT * FROM products
         WHERE id = ?
         AND (? = 1 OR seller_id = ?)"
    );

    $stmt->bind_param(
        'iii', $id, $isAdmin, $userId
    );

    $stmt->execute();

    $product = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $product;
}

// ================================
// 2. XU LY DU LIEU TU FORM
// ================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');
    $id = (int) postText('id');

    $newImage = null;

    try {

        // ----------------------------
        // THEM HOAC SUA SAN PHAM
        // ----------------------------

        if ($action === 'save') {

            $categoryId = (int) postText('category_id');
            $sku = strtoupper(postText('sku'));
            $name = postText('name');
            $description = postText('description');

            $price = filter_var(
                postText('price'),
                FILTER_VALIDATE_INT
            );

            $oldPrice = postText('old_price') === ''
                ? null
                : filter_var(
                    postText('old_price'),
                    FILTER_VALIDATE_INT
                );

            $stock = filter_var(
                postText('stock'),
                FILTER_VALIDATE_INT
            );

            $featured = postText('featured') === '1'
                ? 1 : 0;

            $status = postText('status') === '1'
                ? 1 : 0;

            // Kiem tra du lieu
            if ($name === '' ||
                mb_strlen($name) > 255) {

                throw new DomainException(
                    'Tên sản phẩm không hợp lệ.'
                );
            }

            if (!preg_match(
                '/^[A-Z0-9_-]{1,50}$/',
                $sku
            )) {

                throw new DomainException(
                    'Mã sản phẩm không hợp lệ.'
                );
            }

            if ($price === false ||
                $price < 0 ||
                $price > 99999999999999) {

                throw new DomainException(
                    'Giá bán không hợp lệ.'
                );
            }

            if ($oldPrice === false ||
                ($oldPrice !== null &&
                ($oldPrice <= $price ||
                 $oldPrice > 99999999999999))) {

                throw new DomainException(
                    'Giá cũ phải lớn hơn giá bán.'
                );
            }

            if ($stock === false ||
                $stock < 0 ||
                $stock > 1000000000) {

                throw new DomainException(
                    'Số lượng tồn kho không hợp lệ.'
                );
            }

            // Kiem tra danh muc ton tai
            $stmt = $conn->prepare(
                "SELECT id FROM categories
                 WHERE id = ?"
            );

            $stmt->bind_param('i', $categoryId);

            $stmt->execute();

            $categoryExists =
                $stmt->get_result()->num_rows > 0;

            $stmt->close();

            if (!$categoryExists) {
                throw new DomainException(
                    'Danh mục không tồn tại.'
                );
            }

            // Kiem tra quyen khi chinh sua
            $oldProduct = null;

            if ($id > 0) {

                $oldProduct = getManagedProduct(
                    $id, $isAdmin, $userId
                );

                if (!$oldProduct) {

                    http_response_code(403);

                    exit('Bạn không có quyền sửa sản phẩm này.');
                }
            }

            // Xac dinh chu so huu san pham
            if ($oldProduct) {

                // Khong doi chu so huu khi chinh sua
                $sellerId = $oldProduct['seller_id'];

            } elseif ($isAdmin) {

                $sellerId = (int) postText('seller_id');

                if ($sellerId > 0) {

                    $stmt = $conn->prepare(
                        "SELECT id FROM users
                         WHERE id = ?
                         AND role = 'seller'
                         AND status = 1"
                    );

                    $stmt->bind_param('i', $sellerId);
                    $stmt->execute();

                    $validSeller =
                        $stmt->get_result()->num_rows > 0;

                    $stmt->close();

                    if (!$validSeller) {
                        throw new DomainException(
                            'Người bán không hợp lệ.'
                        );
                    }

                } else {

                    $sellerId = null;
                }

            } else {

                $sellerId = $userId;
            }

            // Tai anh neu co
            $newImage = uploadProductImage(
                $_FILES['image'] ?? null
            );

            $image = $newImage
                ?? ($oldProduct['image'] ?? null);

            // ----------------------------
            // CAP NHAT SAN PHAM
            // ----------------------------

            if ($id > 0) {

                $stmt = $conn->prepare(
                    "UPDATE products SET
                        category_id = ?,
                        sku = ?,
                        name = ?,
                        price = ?,
                        old_price = ?,
                        stock = ?,
                        image = ?,
                        description = ?,
                        featured = ?,
                        status = ?
                     WHERE id = ?
                     AND (? = 1 OR seller_id = ?)"
                );

                $stmt->bind_param(
                    'issiiissiiiii',
                    $categoryId,
                    $sku,
                    $name,
                    $price,
                    $oldPrice,
                    $stock,
                    $image,
                    $description,
                    $featured,
                    $status,
                    $id,
                    $isAdmin,
                    $userId
                );

            } else {

                // ------------------------
                // THEM SAN PHAM MOI
                // ------------------------

                $stmt = $conn->prepare(
                    "INSERT INTO products
                    (category_id, seller_id, sku,
                     name, price, old_price, stock,
                     image, description, featured, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    'iissiiissii',
                    $categoryId,
                    $sellerId,
                    $sku,
                    $name,
                    $price,
                    $oldPrice,
                    $stock,
                    $image,
                    $description,
                    $featured,
                    $status
                );
            }

            $stmt->execute();

            $stmt->close();

            managerFlash(
                $id > 0
                    ? 'Cập nhật sản phẩm thành công.'
                    : 'Thêm sản phẩm thành công.'
            );

            redirect('quanlysanpham.php');
        }

        // ----------------------------
        // AN HOAC KHOI PHUC SAN PHAM
        // ----------------------------

        if ($action === 'toggle' && $id > 0) {

            if (!getManagedProduct(
                $id, $isAdmin, $userId
            )) {

                http_response_code(403);

                exit('Bạn không có quyền thao tác.');
            }

            $stmt = $conn->prepare(
                "UPDATE products
                 SET status = 1 - status
                 WHERE id = ?
                 AND (? = 1 OR seller_id = ?)"
            );

            $stmt->bind_param(
                'iii',
                $id,
                $isAdmin,
                $userId
            );

            $stmt->execute();
            $stmt->close();

            managerFlash(
                'Đã cập nhật trạng thái sản phẩm.'
            );

            redirect('quanlysanpham.php');
        }

    } catch (DomainException $ex) {

        $error = $ex->getMessage();

    } catch (mysqli_sql_exception $ex) {

        if ($ex->getCode() === 1062) {

            $error = 'Mã sản phẩm SKU đã tồn tại.';

        } else {

            error_log($ex->getMessage());

            $error = 'Không thể lưu sản phẩm.';
        }
    }

    // Xoa anh vua tai neu thao tac bi loi
    if ($error && $newImage) {

        $path = __DIR__ . '/images/' . $newImage;

        if (is_file($path)) {
            unlink($path);
        }
    }
}

// ================================
// 3. LAY SAN PHAM CAN SUA
// ================================

$editId = (int) ($_GET['edit'] ?? 0);

if ($editId > 0) {

    $row = getManagedProduct(
        $editId, $isAdmin, $userId
    );

    if (!$row) {

        http_response_code(404);

        exit('Không tìm thấy sản phẩm được phép chỉnh sửa.');
    }

    $edit = $row;
}

// ================================
// 4. LAY DANH MUC VA NGUOI BAN
// ================================

$categories = $conn->query(
    "SELECT * FROM categories ORDER BY name"
)->fetch_all(MYSQLI_ASSOC);

$sellers = [];

if ($isAdmin) {

    $sellers = $conn->query(
        "SELECT id, fullname FROM users
         WHERE role = 'seller'
         AND status = 1
         ORDER BY fullname"
    )->fetch_all(MYSQLI_ASSOC);
}

// ================================
// 5. TIM KIEM VA PHAN TRANG
// ================================

$search = isset($_GET['q']) && is_string($_GET['q'])
    ? trim($_GET['q']) : '';

$keyword = '%' . $search . '%';

$page = min(
    100000,
    max(1, (int) ($_GET['page'] ?? 1))
);

$limit = 20;
$offset = ($page - 1) * $limit;

$stmt = $conn->prepare(
    "SELECT p.*,
            c.name AS category_name,
            c.status AS category_status,
            u.fullname AS seller_name
     FROM products p
     JOIN categories c ON c.id = p.category_id
     LEFT JOIN users u ON u.id = p.seller_id
     WHERE (? = 1 OR p.seller_id = ?)
       AND (p.name LIKE ? OR p.sku LIKE ?)
     ORDER BY p.id DESC
     LIMIT 21 OFFSET ?"
);

$stmt->bind_param(
    'iissi',
    $isAdmin,
    $userId,
    $keyword,
    $keyword,
    $offset
);

$stmt->execute();

$products = $stmt->get_result()
                 ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

$hasNext = count($products) > $limit;

if ($hasNext) {
    array_pop($products);
}

// ================================
// 6. THONG KE SAN PHAM
// ================================

$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 1) AS active,
        SUM(stock = 0) AS out_stock
     FROM products
     WHERE (? = 1 OR seller_id = ?)"
);

$stmt->bind_param('ii', $isAdmin, $userId);

$stmt->execute();

$stats = $stmt->get_result()->fetch_assoc();

$stmt->close();

require 'header.php';

?>

<link rel="stylesheet"
      href="<?= url('css/admin.css') ?>">

<main class="container manage-container">

    <div class="manage-layout">

        <!-- MENU BEN TRAI -->
        <aside class="manage-sidebar">

            <div class="manage-brand">

                <i class="fa-solid fa-store"></i>

                <div>
                    <strong>
                        <?= $isAdmin
                            ? 'Admin Center'
                            : 'Seller Center' ?>
                    </strong>

                    <small>Quản lý bán hàng</small>
                </div>

            </div>

            <a href="<?= url(
                $isAdmin
                    ? 'admin/index.php'
                    : 'seller/index.php'
            ) ?>">

                <i class="fa-solid fa-gauge-high"></i>
                Tổng quan

            </a>

            <a class="active"
               href="<?= url('quanlysanpham.php') ?>">

                <i class="fa-solid fa-box"></i>
                Sản phẩm

            </a>

            <?php if ($isAdmin): ?>

                <a href="<?= url('admin/danhmuc.php') ?>">
                    <i class="fa-solid fa-layer-group"></i>
                    Danh mục
                </a>

            <?php endif; ?>

            <a href="<?= url() ?>">
                <i class="fa-solid fa-arrow-left"></i>
                Về trang bán hàng
            </a>

        </aside>

        <!-- NOI DUNG CHINH -->
        <div class="manage-content">

            <div class="manage-heading">

                <div>
                    <span class="eyebrow">
                        PRODUCT MANAGEMENT
                    </span>

                    <h1>Quản lý sản phẩm</h1>

                    <p>
                        Quản lý thông tin, giá bán,
                        hình ảnh và tồn kho.
                    </p>
                </div>

                <a class="btn btn-primary"
                   href="<?= url('quanlysanpham.php#product-form') ?>">

                    <i class="fa-solid fa-plus"></i>
                    Thêm sản phẩm

                </a>

            </div>

            <!-- THONG KE -->
            <div class="manage-stats">

                <div>
                    <i class="fa-solid fa-box"></i>
                    <span>Tổng sản phẩm</span>
                    <strong><?= (int) $stats['total'] ?></strong>
                </div>

                <div>
                    <i class="fa-solid fa-circle-check"></i>
                    <span>Bật bán</span>
                    <strong><?= (int) $stats['active'] ?></strong>
                </div>

                <div>
                    <i class="fa-solid fa-box-open"></i>
                    <span>Hết hàng</span>
                    <strong><?= (int) $stats['out_stock'] ?></strong>
                </div>

            </div>

            <?php if ($success): ?>

                <div class="alert alert-success">
                    <?= e($success) ?>
                </div>

            <?php endif; ?>

            <?php if ($error): ?>

                <div class="alert alert-error">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>

            <!-- FORM THEM SUA SAN PHAM -->
            <section class="manage-panel" id="product-form">

                <h2>
                    <?= $edit['id']
                        ? 'Chỉnh sửa sản phẩm'
                        : 'Thêm sản phẩm mới' ?>
                </h2>

                <form method="POST"
                      enctype="multipart/form-data">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(csrfToken()) ?>">

                    <input type="hidden"
                           name="action"
                           value="save">

                    <input type="hidden"
                           name="id"
                           value="<?= (int) $edit['id'] ?>">

                    <div class="manage-form-grid">

                        <div class="form-group">

                            <label>Mã sản phẩm (SKU)</label>

                            <input type="text"
                                   name="sku"
                                   value="<?= e($edit['sku']) ?>"
                                   placeholder="SP013"
                                   maxlength="50"
                                   required>

                        </div>

                        <div class="form-group">

                            <label>Tên sản phẩm</label>

                            <input type="text"
                                   name="name"
                                   value="<?= e($edit['name']) ?>"
                                   maxlength="255"
                                   required>

                        </div>

                        <div class="form-group">

                            <label>Danh mục</label>

                            <select name="category_id" required>

                                <option value="">
                                    -- Chọn danh mục --
                                </option>

                                <?php foreach ($categories as $c): ?>

                                    <option value="<?= (int) $c['id'] ?>"
                                        <?= $edit['category_id'] == $c['id']
                                            ? 'selected' : '' ?>>

                                        <?= e($c['name']) ?>

                                        <?= !$c['status']
                                            ? ' (Đang ẩn)' : '' ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <?php if ($isAdmin && !$edit['id']): ?>

                            <div class="form-group">

                                <label>Người bán</label>

                                <select name="seller_id">

                                    <option value="0">
                                        Sản phẩm hệ thống
                                    </option>

                                    <?php foreach ($sellers as $s): ?>

                                        <option value="<?= (int) $s['id'] ?>">

                                            <?= e($s['fullname']) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                        <?php endif; ?>

                        <div class="form-group">

                            <label>Giá bán (VNĐ)</label>

                            <input type="number"
                                   name="price"
                                   min="0"
                                   step="1"
                                   value="<?= e($edit['price']) ?>"
                                   required>

                        </div>

                        <div class="form-group">

                            <label>Giá cũ (nếu có)</label>

                            <input type="number"
                                   name="old_price"
                                   min="0"
                                   step="1"
                                   value="<?= e($edit['old_price']) ?>">

                        </div>

                        <div class="form-group">

                            <label>Số lượng tồn kho</label>

                            <input type="number"
                                   name="stock"
                                   min="0"
                                   step="1"
                                   value="<?= (int) $edit['stock'] ?>"
                                   required>

                        </div>

                        <div class="form-group">

                            <label>Trạng thái</label>

                            <select name="status">

                                <option value="1"
                                    <?= $edit['status'] == 1
                                        ? 'selected' : '' ?>>

                                    Đang bán

                                </option>

                                <option value="0"
                                    <?= $edit['status'] == 0
                                        ? 'selected' : '' ?>>

                                    Ngừng bán

                                </option>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Sản phẩm nổi bật</label>

                            <select name="featured">

                                <option value="0"
                                    <?= !$edit['featured']
                                        ? 'selected' : '' ?>>
                                    Không
                                </option>

                                <option value="1"
                                    <?= $edit['featured']
                                        ? 'selected' : '' ?>>
                                    Có
                                </option>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Hình ảnh sản phẩm</label>

                            <input type="file"
                                   name="image"
                                   accept="image/jpeg,image/png,image/webp"
                                   id="productImageInput">

                            <small>JPG, PNG, WEBP. Tối đa 5 MB.</small>

                            <?php $oldImage = productImage($edit['image']); ?>

                            <img id="imagePreview"
                                 class="upload-preview"
                                 alt="Ảnh sản phẩm"
                                 <?php if ($oldImage): ?>
                                     src="<?= e($oldImage) ?>"
                                 <?php else: ?>
                                     hidden
                                 <?php endif; ?>>

                        </div>

                        <div class="form-group full-width">

                            <label>Mô tả sản phẩm</label>

                            <textarea name="description"
                                      rows="5"><?= e($edit['description']) ?></textarea>

                        </div>

                    </div>

                    <button class="btn btn-primary"
                            type="submit">

                        <i class="fa-solid fa-floppy-disk"></i>
                        Lưu sản phẩm

                    </button>

                    <?php if ($edit['id']): ?>

                        <a class="btn btn-outline"
                           href="<?= url('quanlysanpham.php') ?>">

                            Hủy chỉnh sửa

                        </a>

                    <?php endif; ?>

                </form>

            </section>

            <!-- DANH SACH SAN PHAM -->
            <section class="manage-panel">

                <h2>Danh sách sản phẩm</h2>

                <form method="GET"
                      action="<?= url('quanlysanpham.php') ?>"
                      class="manage-search">

                    <input type="search"
                           name="q"
                           value="<?= e($search) ?>"
                           placeholder="Tìm tên hoặc mã sản phẩm...">

                    <button class="btn btn-primary">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        Tìm kiếm
                    </button>

                    <a class="btn btn-outline"
                       href="<?= url('quanlysanpham.php') ?>">
                        Tất cả
                    </a>

                </form>

                <div class="table-wrap">

                    <table class="manage-table">

                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th>Danh mục</th>
                                <th>Giá bán</th>
                                <th>Tồn kho</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($products as $p): ?>

                            <?php $image = productImage($p['image']); ?>

                            <tr>

                                <td>

                                    <div class="table-product">

                                        <?php if ($image): ?>

                                            <img src="<?= e($image) ?>"
                                                 alt="<?= e($p['name']) ?>">

                                        <?php endif; ?>

                                        <div>

                                            <strong><?= e($p['name']) ?></strong>

                                            <small><?= e($p['sku']) ?></small>

                                            <?php if ($isAdmin): ?>

                                                <small>
                                                    <?= e(
                                                        $p['seller_name']
                                                        ?? 'Hệ thống'
                                                    ) ?>
                                                </small>

                                            <?php endif; ?>

                                        </div>

                                    </div>

                                </td>

                                <td>

                                    <?= e($p['category_name']) ?>

                                    <?php if (!$p['category_status']): ?>
                                        <small>(Đang ẩn)</small>
                                    <?php endif; ?>

                                </td>

                                <td class="table-price">

                                    <?= money($p['price']) ?>

                                </td>

                                <td>

                                    <?= (int) $p['stock'] ?>

                                </td>

                                <td>

                                    <span class="status-tag
                                        <?= $p['status'] && $p['category_status']
                                            ? 'status-active'
                                            : 'status-hidden' ?>">

                                        <?php if (!$p['status']): ?>

                                            Ngừng bán

                                        <?php elseif (!$p['category_status']): ?>

                                            Danh mục ẩn

                                        <?php elseif ($p['stock'] == 0): ?>

                                            Hết hàng

                                        <?php else: ?>

                                            Đang bán

                                        <?php endif; ?>

                                    </span>

                                </td>

                                <td>

                                    <div class="table-actions">

                                        <a class="action-edit"
                                           href="?edit=<?= (int) $p['id'] ?>#product-form">

                                            <i class="fa-solid fa-pen"></i>
                                            Sửa

                                        </a>

                                        <form method="POST"
                                              onsubmit="return confirm('Thay đổi trạng thái sản phẩm?')">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e(csrfToken()) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="toggle">

                                            <input type="hidden"
                                                   name="id"
                                                   value="<?= (int) $p['id'] ?>">

                                            <button type="submit"
                                                    class="action-hide">

                                                <?= $p['status']
                                                    ? 'Ẩn'
                                                    : 'Hiện' ?>

                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$products): ?>

                            <tr>

                                <td colspan="6">
                                    Không tìm thấy sản phẩm.
                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- PHAN TRANG -->
                <div class="pagination">

                    <?php if ($page > 1): ?>

                        <a class="btn btn-outline"
                           href="?<?= e(http_build_query([
                               'q' => $search,
                               'page' => $page - 1
                           ])) ?>">

                            Trang trước

                        </a>

                    <?php endif; ?>

                    <span>Trang <?= $page ?></span>

                    <?php if ($hasNext): ?>

                        <a class="btn btn-outline"
                           href="?<?= e(http_build_query([
                               'q' => $search,
                               'page' => $page + 1
                           ])) ?>">

                            Trang sau

                        </a>

                    <?php endif; ?>

                </div>

            </section>

        </div>

    </div>

</main>

<?php require 'footer.php'; ?>
