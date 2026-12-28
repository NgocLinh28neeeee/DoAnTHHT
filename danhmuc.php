<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

requireRole('admin');

handlePost(function ($action) {

    $id = postInt('id');

    $category = $id > 0
        ? dbRow("SELECT * FROM categories WHERE id = ? FOR UPDATE", [$id])
        : null;

    if ($id > 0 && !$category) {
        throw new DomainException('Danh mục không tồn tại.');
    }

    if ($action === 'toggle' && $category) {

        dbRun("UPDATE categories SET status = 1 - status WHERE id = ?", [$id]);
        audit('category_toggle', 'category#' . $id, $category['name']);

        return 'Đã cập nhật trạng thái danh mục.';
    }

    if ($action === 'delete' && $category) {

        if (dbVal("SELECT 1 FROM products WHERE category_id = ? LIMIT 1", [$id]) ||
            dbVal("SELECT 1 FROM categories WHERE parent_id = ? LIMIT 1", [$id])) {
            throw new DomainException('Danh mục còn sản phẩm hoặc danh mục con. Hãy chuyển chúng đi trước.');
        }

        dbRun("DELETE FROM categories WHERE id = ?", [$id]);
        audit('category_delete', 'category#' . $id, $category['name']);

        return 'Đã xóa danh mục.';
    }

    if ($action !== 'save') {
        return null;
    }

    $name = postText('name');
    $slug = strtolower(postText('slug'));
    $parentId = postInt('parent_id');

    if ($name === '' || mb_strlen($name) > 150) {
        throw new DomainException('Tên danh mục không hợp lệ.');
    }

    if (strlen($slug) > 150 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
        throw new DomainException('Slug chỉ gồm chữ thường không dấu, số và gạch ngang.');
    }

    if (dbVal("SELECT id FROM categories WHERE slug = ? AND id <> ?", [$slug, $id])) {
        throw new DomainException('Slug danh mục đã tồn tại.');
    }

    // Toi da hai cap: cha va con
    if ($parentId > 0) {

        if ($parentId === $id || !dbVal(
            "SELECT id FROM categories WHERE id = ? AND parent_id IS NULL", [$parentId]
        )) {
            throw new DomainException('Danh mục cha không hợp lệ.');
        }

        if ($id > 0 && dbVal("SELECT 1 FROM categories WHERE parent_id = ? LIMIT 1", [$id])) {
            throw new DomainException('Danh mục đang có danh mục con nên không thể nằm trong danh mục khác.');
        }
    }

    $values = [$name, $slug, $parentId ?: null, postText('status') === '1' ? 1 : 0];

    if ($id > 0) {
        $values[] = $id;
        dbRun("UPDATE categories SET name = ?, slug = ?, parent_id = ?, status = ? WHERE id = ?", $values);
    } else {
        dbRun("INSERT INTO categories (name, slug, parent_id, status) VALUES (?, ?, ?, ?)", $values);
        $id = (int) $GLOBALS['conn']->insert_id;
    }

    audit('category_save', 'category#' . $id, $name);

    return 'Đã lưu danh mục.';

}, 'frontend/admin/danhmuc.php');

$edit = getInt('edit') > 0
    ? dbRow("SELECT * FROM categories WHERE id = ?", [getInt('edit')])
    : ['id' => 0, 'name' => '', 'slug' => '', 'status' => 1, 'parent_id' => null];

if (!$edit) {
    abortPage(404, 'Danh mục không tồn tại.');
}

$categories = dbAll(
    "SELECT c.*, p.name AS parent_name,
        (SELECT COUNT(*) FROM products x WHERE x.category_id = c.id) AS total
     FROM categories c LEFT JOIN categories p ON p.id = c.parent_id
     ORDER BY COALESCE(c.parent_id, c.id), c.parent_id IS NOT NULL, c.id"
);

// Form chi mo khi bam Them hoac Sua
$showForm = $edit['id'] || getStr('new') === '1';

pageStart('Danh mục', 'Danh mục cha và danh mục con của sản phẩm.',
    '<a class="btn btn-primary" href="?new=1"><i class="fa-solid fa-plus"></i> Thêm danh mục</a>');
?>

<?php if ($showForm): ?>

<section class="manage-panel" id="category-form">

    <h2><?= $edit['id'] ? 'Sửa danh mục' : 'Thêm danh mục' ?></h2>

    <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
        <div class="manage-form-grid">
            <div class="form-group"><label for="name">Tên danh mục</label>
                <input name="name" id="name" maxlength="150" value="<?= e($edit['name']) ?>" required></div>
            <div class="form-group"><label for="slug">Slug</label>
                <input name="slug" id="slug" maxlength="150" placeholder="noi-that" value="<?= e($edit['slug']) ?>" required></div>
            <div class="form-group"><label for="parent_id">Danh mục cha</label>
                <select name="parent_id" id="parent_id">
                    <option value="0">Không có (là danh mục cha)</option>
                    <?php foreach ($categories as $c): ?>
                        <?php if ($c['parent_id'] === null && (int) $c['id'] !== (int) $edit['id']): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) $edit['parent_id'] === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select></div>
            <div class="form-group"><label for="status">Trạng thái</label>
                <select name="status" id="status">
                    <option value="1">Hiển thị</option>
                    <option value="0" <?= $edit['status'] ? '' : 'selected' ?>>Đang ẩn</option>
                </select></div>
        </div>
        <button class="btn btn-primary" name="action" value="save">Lưu danh mục</button>
        <a class="btn btn-outline" href="<?= url('frontend/admin/danhmuc.php') ?>">Hủy</a>
    </form>

</section>

<?php endif; ?>

<section class="manage-panel">
    <div class="table-wrap"><table class="manage-table">
        <thead><tr><th>Danh mục</th><th>Slug</th><th>Sản phẩm</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
        <tbody>
        <?php foreach ($categories as $c): ?>
            <tr>
                <td><?= $c['parent_name'] ? '<small>' . e($c['parent_name']) . ' ›</small> ' : '' ?>
                    <strong><?= e($c['name']) ?></strong></td>
                <td><?= e($c['slug']) ?></td>
                <td><?= (int) $c['total'] ?></td>
                <td><?= tag($c['status'] ? 'Hiển thị' : 'Đang ẩn', $c['status']) ?></td>
                <td><form method="POST" class="table-actions">
                    <?= csrfField() ?>
                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <a class="action-icon is-edit" href="?edit=<?= (int) $c['id'] ?>"
                       title="Sửa" aria-label="Sửa"><i class="fa-solid fa-pen"></i></a>
                    <button class="action-icon is-view" name="action" value="toggle"
                            title="<?= $c['status'] ? 'Ẩn' : 'Hiện' ?>" aria-label="<?= $c['status'] ? 'Ẩn' : 'Hiện' ?>">
                        <i class="fa-solid <?= $c['status'] ? 'fa-eye' : 'fa-eye-slash' ?>"></i></button>
                    <button class="action-icon is-delete" name="action" value="delete"
                            title="Xóa" aria-label="Xóa"
                            onclick="return confirm('Xóa danh mục này?')"><i class="fa-solid fa-trash"></i></button>
                </form></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<?php pageEnd(); ?>