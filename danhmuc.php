
<?php

require_once __DIR__ . '/../functions.php';

// Chi Admin duoc quan ly danh muc
$admin = requireRole('admin');

$pageTitle = 'Quản lý danh mục';

$error = '';
$success = getManagerFlash();

$edit = [
    'id' => 0,
    'name' => '',
    'slug' => '',
    'status' => 1
];

// ================================
// 1. XU LY THEM, SUA, AN DANH MUC
// ================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');
    $id = (int) postText('id');

    try {

        // Them hoac sua
        if ($action === 'save') {

            $name = postText('name');
            $slug = strtolower(postText('slug'));
            $status = postText('status') === '1' ? 1 : 0;

            if ($name === '' ||
                mb_strlen($name) > 150) {

                throw new DomainException(
                    'Tên danh mục không hợp lệ.'
                );
            }

            if (strlen($slug) > 150 ||
                !preg_match(
                    '/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                    $slug
                )) {

                throw new DomainException(
                    'Slug chỉ được chứa chữ thường không dấu, số và dấu gạch ngang.'
                );
            }

            if ($id > 0) {

                $stmt = $conn->prepare(
                    "UPDATE categories
                     SET name = ?, slug = ?, status = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    'ssii',
                    $name,
                    $slug,
                    $status,
                    $id
                );

            } else {

                $stmt = $conn->prepare(
                    "INSERT INTO categories
                     (name, slug, status)
                     VALUES (?, ?, ?)"
                );

                $stmt->bind_param(
                    'ssi',
                    $name,
                    $slug,
                    $status
                );
            }

            $stmt->execute();
            $stmt->close();

            managerFlash('Lưu danh mục thành công.');

            redirect('admin/danhmuc.php');
        }

        // An hoac khoi phuc danh muc
        if ($action === 'toggle' && $id > 0) {

            $stmt = $conn->prepare(
                "UPDATE categories
                 SET status = 1 - status
                 WHERE id = ?"
            );

            $stmt->bind_param('i', $id);

            $stmt->execute();
            $stmt->close();

            managerFlash(
                'Đã cập nhật trạng thái danh mục.'
            );

            redirect('admin/danhmuc.php');
        }

    } catch (DomainException $ex) {

        $error = $ex->getMessage();

    } catch (mysqli_sql_exception $ex) {

        if ($ex->getCode() === 1062) {

            $error = 'Slug danh mục đã tồn tại.';

        } else {

            error_log($ex->getMessage());

            $error = 'Không thể lưu danh mục.';
        }
    }
}

// ================================
// 2. LAY DANH MUC CAN CHINH SUA
// ================================

$editId = (int) ($_GET['edit'] ?? 0);

if ($editId > 0) {

    $stmt = $conn->prepare(
        "SELECT * FROM categories WHERE id = ?"
    );

    $stmt->bind_param('i', $editId);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$row) {
        http_response_code(404);
        exit('Danh mục không tồn tại.');
    }

    $edit = $row;
}

// ================================
// 3. LAY DANH SACH DANH MUC
// ================================

$categories = $conn->query(
    "SELECT c.*,
        (SELECT COUNT(*)
         FROM products p
         WHERE p.category_id = c.id) AS total_products
     FROM categories c
     ORDER BY c.id ASC"
)->fetch_all(MYSQLI_ASSOC);

require __DIR__ . '/../header.php';

?>

<link rel="stylesheet"
      href="<?= url('css/admin.css') ?>">

<main class="container manage-container">

    <div class="manage-layout">

        <!-- MENU QUAN TRI -->
        <aside class="manage-sidebar">

            <div class="manage-brand">
                <i class="fa-solid fa-shield-halved"></i>
                <div>
                    <strong>Admin Center</strong>
                    <small>Quản trị hệ thống</small>
                </div>
            </div>

            <a href="<?= url('admin/index.php') ?>">
                <i class="fa-solid fa-gauge-high"></i>
                Tổng quan
            </a>

            <a href="<?= url('quanlysanpham.php') ?>">
                <i class="fa-solid fa-box"></i>
                Sản phẩm
            </a>

            <a class="active"
               href="<?= url('admin/danhmuc.php') ?>">
                <i class="fa-solid fa-layer-group"></i>
                Danh mục
            </a>

            <a href="<?= url() ?>">
                <i class="fa-solid fa-arrow-left"></i>
                Về trang bán hàng
            </a>

        </aside>

        <!-- NOI DUNG -->
        <div class="manage-content">

            <div class="manage-heading">

                <div>
                    <span class="eyebrow">CATEGORY MANAGEMENT</span>
                    <h1>Quản lý danh mục</h1>
                    <p>Thêm và tổ chức các nhóm sản phẩm.</p>
                </div>

                <a class="btn btn-primary"
                   href="<?= url('admin/danhmuc.php#category-form') ?>">
                    <i class="fa-solid fa-plus"></i>
                    Thêm danh mục
                </a>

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

            <!-- FORM THEM SUA -->
            <section class="manage-panel"
                     id="category-form">

                <h2>
                    <?= $edit['id']
                        ? 'Chỉnh sửa danh mục'
                        : 'Thêm danh mục mới' ?>
                </h2>

                <form method="POST">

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

                            <label>Tên danh mục</label>

                            <input type="text"
                                   name="name"
                                   value="<?= e($edit['name']) ?>"
                                   placeholder="Ví dụ: Nội thất"
                                   maxlength="150"
                                   required>

                        </div>

                        <div class="form-group">

                            <label>Slug</label>

                            <input type="text"
                                   name="slug"
                                   value="<?= e($edit['slug']) ?>"
                                   placeholder="Ví dụ: noi-that"
                                   maxlength="150"
                                   required>

                        </div>

                        <div class="form-group">

                            <label>Trạng thái</label>

                            <select name="status">

                                <option value="1"
                                    <?= $edit['status'] == 1
                                        ? 'selected' : '' ?>>
                                    Đang hiển thị
                                </option>

                                <option value="0"
                                    <?= $edit['status'] == 0
                                        ? 'selected' : '' ?>>
                                    Đang ẩn
                                </option>

                            </select>

                        </div>

                    </div>

                    <button type="submit"
                            class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk"></i>
                        Lưu danh mục
                    </button>

                    <?php if ($edit['id']): ?>

                        <a class="btn btn-outline"
                           href="<?= url('admin/danhmuc.php') ?>">
                            Hủy chỉnh sửa
                        </a>

                    <?php endif; ?>

                </form>

            </section>

            <!-- DANH SACH DANH MUC -->
            <section class="manage-panel">

                <h2>
                    Danh sách danh mục
                    (<?= count($categories) ?>)
                </h2>

                <div class="table-wrap">

                    <table class="manage-table">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Tên danh mục</th>
                                <th>Slug</th>
                                <th>Sản phẩm</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($categories as $c): ?>

                            <tr>

                                <td><?= (int) $c['id'] ?></td>

                                <td>
                                    <strong><?= e($c['name']) ?></strong>
                                </td>

                                <td><?= e($c['slug']) ?></td>

                                <td><?= (int) $c['total_products'] ?></td>

                                <td>

                                    <span class="status-tag
                                        <?= $c['status']
                                            ? 'status-active'
                                            : 'status-hidden' ?>">

                                        <?= $c['status']
                                            ? 'Hiển thị'
                                            : 'Đang ẩn' ?>

                                    </span>

                                </td>

                                <td>

                                    <div class="table-actions">

                                        <a class="action-edit"
                                           href="?edit=<?= (int) $c['id'] ?>#category-form">

                                            <i class="fa-solid fa-pen"></i>
                                            Sửa

                                        </a>

                                        <form method="POST"
                                              onsubmit="return confirm('Thay đổi trạng thái danh mục?')">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e(csrfToken()) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="toggle">

                                            <input type="hidden"
                                                   name="id"
                                                   value="<?= (int) $c['id'] ?>">

                                            <button class="action-hide"
                                                    type="submit">

                                                <?= $c['status']
                                                    ? 'Ẩn'
                                                    : 'Hiện' ?>

                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </div>

    </div>

</main>

<?php require __DIR__ . '/../footer.php'; ?>
