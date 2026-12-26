<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

$admin = requireRole('admin');

$pageTitle = 'Quản lý voucher';

$error = '';
$success = getManagerFlash();

$edit = [
    'id' => 0,
    'code' => '',
    'discount_type' => 'percent',
    'discount_value' => '',
    'min_order' => 0,
    'max_discount' => '',
    'usage_limit' => 100,
    'start_date' => date('Y-m-d'),
    'end_date' => date('Y-m-d', strtotime('+30 days')),
    'status' => 1
];

// XU LY THEM, SUA, AN VOUCHER

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');
    $id = (int) postText('id');

    try {

        if ($action === 'save') {

            $code = strtoupper(postText('code'));
            $type = postText('discount_type');

            $value = filter_var(
                postText('discount_value'),
                FILTER_VALIDATE_INT
            );

            $min = filter_var(
                postText('min_order'),
                FILTER_VALIDATE_INT
            );

            $max = postText('max_discount') === ''
                ? null
                : filter_var(
                    postText('max_discount'),
                    FILTER_VALIDATE_INT
                );

            $limit = filter_var(
                postText('usage_limit'),
                FILTER_VALIDATE_INT
            );

            $start = postText('start_date');
            $end = postText('end_date');

            $status = postText('status') === '1'
                ? 1 : 0;

            if (!preg_match('/^[A-Z0-9_-]{1,50}$/', $code)) {

                throw new DomainException(
                    'Mã voucher không hợp lệ.'
                );
            }

            if (!in_array($type, ['percent', 'fixed'], true)) {

                throw new DomainException(
                    'Loại giảm giá không hợp lệ.'
                );
            }

            if ($value === false ||
                $value <= 0 ||
                $value > 1000000000 ||
                ($type === 'percent' && $value > 100)) {

                throw new DomainException(
                    'Giá trị giảm không hợp lệ.'
                );
            }

            if ($min === false ||
                $min < 0 ||
                $min > 1000000000 ||
                $max === false ||
                ($max !== null &&
                    ($max <= 0 || $max > 1000000000)) ||
                $limit === false ||
                $limit < 1 ||
                $limit > 1000000) {

                throw new DomainException(
                    'Điều kiện sử dụng không hợp lệ.'
                );
            }

            foreach ([$start, $end] as $date) {

                $d = DateTime::createFromFormat(
                    '!Y-m-d', $date
                );

                if (!$d || $d->format('Y-m-d') !== $date) {

                    throw new DomainException(
                        'Ngày sử dụng không hợp lệ.'
                    );
                }
            }

            if ($end < $start) {

                throw new DomainException(
                    'Ngày kết thúc phải sau hoặc bằng ngày bắt đầu.'
                );
            }

            $conn->begin_transaction();

            if ($id > 0) {

                $check = $conn->prepare(
                    "SELECT used_count FROM vouchers
                     WHERE id = ? AND seller_id IS NULL FOR UPDATE"
                );

                $check->bind_param('i', $id);
                $check->execute();

                $old = $check->get_result()->fetch_assoc();

                $check->close();

                if (!$old || $limit < $old['used_count']) {

                    throw new DomainException(
                        'Voucher không tồn tại hoặc giới hạn thấp hơn số lượt đã sử dụng.'
                    );
                }

                $stmt = $conn->prepare(
                    "UPDATE vouchers SET
                        code = ?,
                        discount_type = ?,
                        discount_value = ?,
                        min_order = ?,
                        max_discount = ?,
                        usage_limit = ?,
                        start_date = ?,
                        end_date = ?,
                        status = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    'ssiiiissii',
                    $code, $type, $value, $min,
                    $max, $limit, $start, $end,
                    $status, $id
                );

            } else {

                $stmt = $conn->prepare(
                    "INSERT INTO vouchers
                    (code, discount_type, discount_value,
                     min_order, max_discount, usage_limit,
                     start_date, end_date, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    'ssiiiissi',
                    $code, $type, $value, $min,
                    $max, $limit, $start, $end,
                    $status
                );
            }

            $stmt->execute();
            $stmt->close();

            audit('voucher_save', 'voucher ' . $code, "$type $value");

            $conn->commit();

            managerFlash('Lưu voucher thành công.');

            redirect('frontend/admin/voucher.php');
        }

        if ($action === 'toggle' && $id > 0) {

            $stmt = $conn->prepare(
                "UPDATE vouchers
                 SET status = 1 - status
                 WHERE id = ?"
            );

            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();

            audit('voucher_toggle', 'voucher#' . $id);

            managerFlash('Đã cập nhật trạng thái voucher.');

            redirect('frontend/admin/voucher.php');
        }

        // Chi xoa ma chua dung; ma da dung thi khoa de giu lich su
        if ($action === 'delete' && $id > 0) {

            $conn->begin_transaction();

            if (dbVal(
                "SELECT 1 FROM orders WHERE voucher_id = ? LIMIT 1", [$id]
            )) {
                throw new DomainException(
                    'Voucher đã có đơn hàng sử dụng. Hãy khóa thay vì xóa.'
                );
            }

            dbRun("DELETE FROM voucher_saves WHERE voucher_id = ?", [$id]);
            dbRun("DELETE FROM vouchers WHERE id = ?", [$id]);

            audit('voucher_delete', 'voucher#' . $id);

            $conn->commit();

            managerFlash('Đã xóa voucher.');

            redirect('frontend/admin/voucher.php');
        }

    } catch (DomainException $ex) {

        $conn->rollback();

        $error = $ex->getMessage();

    } catch (mysqli_sql_exception $ex) {

        $conn->rollback();

        error_log($ex->getMessage());

        $error = $ex->getCode() === 1062
            ? 'Mã voucher đã tồn tại.'
            : 'Không thể lưu voucher.';
    }
}

// LAY VOUCHER CAN SUA

$editId = (int) ($_GET['edit'] ?? 0);

if ($editId > 0) {

    $stmt = $conn->prepare(
        "SELECT * FROM vouchers WHERE id = ? AND seller_id IS NULL"
    );

    $stmt->bind_param('i', $editId);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$row) {
        abortPage(404, 'Voucher không tồn tại.');
    }

    $edit = $row;
}

// DANH SACH VOUCHER

$vouchers = $conn->query(
    "SELECT v.*, s.name AS shop_name FROM vouchers v
     LEFT JOIN shops s ON s.seller_id = v.seller_id
     ORDER BY v.id DESC"
)->fetch_all(MYSQLI_ASSOC);

require __DIR__ . '/../giao_dien_chung/header.php';
?>

<main class="container manage-container">

    <div>

        
        <div class="manage-content">

            <div class="manage-heading">
                <div>
                    <span class="eyebrow">
                        PROMOTION MANAGEMENT
                    </span>
                    <h1>Quản lý mã giảm giá</h1>
                    <p>Thiết lập chương trình ưu đãi.</p>
                </div>

                <a class="btn btn-primary"
                   href="<?= url('frontend/admin/voucher.php#voucher-form') ?>">
                    + Thêm voucher
                </a>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <?= e($success) ?>
                </div>
            <?php endif; ?>

            <section class="manage-panel" id="voucher-form">

                <h2>
                    <?= $edit['id']
                        ? 'Chỉnh sửa voucher'
                        : 'Thêm voucher mới' ?>
                </h2>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(csrfToken()) ?>">

                    <input type="hidden"
                           name="action" value="save">

                    <input type="hidden"
                           name="id"
                           value="<?= (int) $edit['id'] ?>">

                    <div class="manage-form-grid">

                        <div class="form-group">
                            <label>Mã giảm giá</label>
                            <input name="code"
                                   maxlength="50"
                                   value="<?= e($edit['code']) ?>"
                                   placeholder="MINT20"
                                   required>
                        </div>

                        <div class="form-group">
                            <label>Loại giảm giá</label>
                            <select name="discount_type">
                                <option value="percent"
                                    <?= $edit['discount_type'] === 'percent'
                                        ? 'selected' : '' ?>>
                                    Theo phần trăm (%)
                                </option>
                                <option value="fixed"
                                    <?= $edit['discount_type'] === 'fixed'
                                        ? 'selected' : '' ?>>
                                    Theo số tiền (VNĐ)
                                </option>
                            </select>
                        </div>

                        <?php
                        $fields = [
                            'discount_value' => 'Giá trị giảm',
                            'min_order' => 'Đơn hàng tối thiểu',
                            'max_discount' => 'Số tiền giảm tối đa (không bắt buộc)',
                            'usage_limit' => 'Giới hạn lượt dùng'
                        ];
                        ?>

                        <?php foreach ($fields as $key => $label): ?>

                            <div class="form-group">

                                <label><?= e($label) ?></label>

                                <input type="number"
                                       name="<?= e($key) ?>"
                                       min="<?= in_array($key, ['discount_value', 'usage_limit', 'max_discount']) ? 1 : 0 ?>"
                                       step="1"
                                       value="<?= e($edit[$key]) ?>"
                                       <?= $key !== 'max_discount'
                                           ? 'required' : '' ?>>

                            </div>

                        <?php endforeach; ?>

                        <div class="form-group">
                            <label>Ngày bắt đầu</label>
                            <input type="date"
                                   name="start_date"
                                   value="<?= e($edit['start_date']) ?>"
                                   required>
                        </div>

                        <div class="form-group">
                            <label>Ngày kết thúc</label>
                            <input type="date"
                                   name="end_date"
                                   value="<?= e($edit['end_date']) ?>"
                                   required>
                        </div>

                        <div class="form-group">
                            <label>Trạng thái</label>
                            <select name="status">
                                <option value="1"
                                    <?= $edit['status'] == 1
                                        ? 'selected' : '' ?>>
                                    Hoạt động
                                </option>
                                <option value="0"
                                    <?= $edit['status'] == 0
                                        ? 'selected' : '' ?>>
                                    Vô hiệu hóa
                                </option>
                            </select>
                        </div>

                    </div>

                    <button class="btn btn-primary"
                            type="submit">
                        <i class="fa-solid fa-floppy-disk"></i>
                        Lưu voucher
                    </button>

                    <?php if ($edit['id']): ?>
                        <a class="btn btn-outline"
                           href="<?= url('frontend/admin/voucher.php') ?>">
                            Hủy chỉnh sửa
                        </a>
                    <?php endif; ?>

                </form>

            </section>

            <section class="manage-panel">

                <h2>Danh sách voucher</h2>

                <div class="table-wrap">

                    <table class="manage-table">

                        <thead>
                            <tr>
                                <th>Mã</th>
                                <th>Giảm giá</th>
                                <th>Đơn tối thiểu</th>
                                <th>Đã dùng</th>
                                <th>Hết hạn</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($vouchers as $v): ?>

                            <tr>

                                <td>
                                    <strong><?= e($v['code']) ?></strong>
                                    <br><small><?= e($v['seller_id'] === null
                                        ? 'Toàn hệ thống'
                                        : ($v['shop_name'] ?? 'Cửa hàng')) ?></small>
                                </td>

                                <td>
                                    <?= $v['discount_type'] === 'percent'
                                        ? (int) $v['discount_value'] . '%'
                                        : money($v['discount_value']) ?>
                                </td>

                                <td><?= money($v['min_order']) ?></td>

                                <td>
                                    <?= (int) $v['used_count'] ?>
                                    /
                                    <?= (int) $v['usage_limit'] ?>
                                </td>

                                <td><?= e($v['end_date']) ?></td>

                                <td>

                                    <span class="status-tag
                                        <?= $v['status']
                                            ? 'status-active'
                                            : 'status-hidden' ?>">

                                        <?= !$v['status']
                                            ? 'Đã khóa'
                                            : (
                                                $v['end_date'] < date('Y-m-d')
                                                    ? 'Hết hạn'
                                                    : (
                                                        $v['start_date'] > date('Y-m-d')
                                                            ? 'Chưa bắt đầu'
                                                            : (
                                                                $v['used_count'] >= $v['usage_limit']
                                                                    ? 'Hết lượt'
                                                                    : 'Hoạt động'
                                                            )
                                                    )
                                            ) ?>

                                    </span>

                                </td>

                                <td>

                                    <div class="table-actions">

                                        <?php if ($v['seller_id'] === null): ?>
                                            <a class="action-edit"
                                               href="?edit=<?= (int) $v['id'] ?>#voucher-form">
                                                Sửa
                                            </a>
                                        <?php endif; ?>

                                        <form method="POST"
                                              onsubmit="return confirm('Xóa voucher này?')">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="id"
                                                   value="<?= (int) $v['id'] ?>">
                                            <button class="action-hide"
                                                    name="action"
                                                    value="delete">Xóa</button>
                                        </form>

                                        <form method="POST">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e(csrfToken()) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="toggle">

                                            <input type="hidden"
                                                   name="id"
                                                   value="<?= (int) $v['id'] ?>">

                                            <button class="action-hide"
                                                    type="submit">
                                                <?= $v['status']
                                                    ? 'Khóa' : 'Mở' ?>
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

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>
