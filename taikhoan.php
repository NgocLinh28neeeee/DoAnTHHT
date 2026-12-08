<?php

require_once __DIR__ . '/../functions.php';

// =============================================
// 1. KIEM TRA QUYEN QUAN TRI VIEN
// =============================================

$admin = requireRole('admin');

$adminId = (int) $admin['id'];

$pageTitle = 'Quản lý tài khoản';

$error = '';
$success = getManagerFlash();

// =============================================
// 2. XU LY CAC THAO TAC CUA ADMIN
// =============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');

    $targetId = filter_var(
        postText('user_id'),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $note = postText('admin_note');

    $inTransaction = false;

    try {

        // Kiem tra tai khoan

        if (!$targetId || $targetId === $adminId) {
            throw new DomainException(
                'Tài khoản không hợp lệ.'
            );
        }

        // Kiem tra thao tac

        if (!in_array(
            $action,
            ['lock', 'unlock', 'approve', 'reject', 'revoke'],
            true
        )) {
            throw new DomainException(
                'Thao tác không hợp lệ.'
            );
        }

        if (mb_strlen($note) > 500) {
            throw new DomainException(
                'Phản hồi không được quá 500 ký tự.'
            );
        }

        // Bat dau Transaction

        $conn->begin_transaction();

        $inTransaction = true;

        // Lay va khoa tai khoan can xu ly

        $stmt = $conn->prepare(
            "SELECT id, role, status
             FROM users
             WHERE id = ?
             FOR UPDATE"
        );

        $stmt->bind_param('i', $targetId);

        $stmt->execute();

        $target = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        // Bao ve tai khoan Admin

        if (!$target || $target['role'] === 'admin') {
            throw new DomainException(
                'Không được thay đổi tài khoản quản trị.'
            );
        }

        // =========================================
        // 2.1. KHOA HOAC MO KHOA TAI KHOAN
        // =========================================

        if ($action === 'lock' ||
            $action === 'unlock') {

            $status = $action === 'lock' ? 0 : 1;

            $stmt = $conn->prepare(
                "UPDATE users
                 SET status = ?
                 WHERE id = ?
                 AND role <> 'admin'"
            );

            $stmt->bind_param(
                'ii',
                $status,
                $targetId
            );

            $stmt->execute();

            $stmt->close();

            $resultMessage = $status
                ? 'Đã mở khóa tài khoản.'
                : 'Đã khóa tài khoản.';

        // =========================================
        // 2.2. THU HOI QUYEN NGUOI BAN
        // =========================================

        } elseif ($action === 'revoke') {

            // Kiem tra tai khoan co phai Seller

            if ($target['role'] !== 'seller') {

                throw new DomainException(
                    'Tài khoản này không phải người bán.'
                );
            }

            // Chuyen quyen Seller ve Customer

            $stmt = $conn->prepare(
                "UPDATE users
                 SET role = 'customer'
                 WHERE id = ?
                 AND role = 'seller'"
            );

            $stmt->bind_param('i', $targetId);

            $stmt->execute();

            if ($stmt->affected_rows !== 1) {

                throw new DomainException(
                    'Không thể thu hồi quyền người bán.'
                );
            }

            $stmt->close();

            // An cac san pham cua nguoi ban
            // Khong xoa du lieu san pham
            // Khong xoa lich su don hang

            $stmt = $conn->prepare(
                "UPDATE products
                 SET status = 0
                 WHERE seller_id = ?"
            );

            $stmt->bind_param('i', $targetId);

            $stmt->execute();

            $stmt->close();

            // Noi dung phan hoi thu hoi quyen

            $revokeNote = $note !== ''
                ? $note
                : 'Admin đã thu hồi quyền bán hàng.';

            // Cap nhat yeu cau dang ky ban hang
            // Cho phep khach hang dang ky ban hang lai

            $stmt = $conn->prepare(
                "UPDATE seller_requests

                 SET status = 'rejected',
                     admin_note = ?,
                     reviewed_by = ?,
                     reviewed_at = NOW()

                 WHERE user_id = ?

                 AND status IN ('approved', 'pending')"
            );

            $stmt->bind_param(
                'sii',
                $revokeNote,
                $adminId,
                $targetId
            );

            $stmt->execute();

            $stmt->close();

            $resultMessage =
                'Đã thu hồi quyền bán hàng và ẩn sản phẩm. '
                . 'Tài khoản đã chuyển về Khách hàng.';

        // =========================================
        // 2.3. XET DUYET YEU CAU BAN HANG
        // =========================================

        } else {

            // Chi xet duyet tai khoan Customer

            if ($target['role'] !== 'customer') {

                throw new DomainException(
                    'Tài khoản không còn là Customer.'
                );
            }

            // Lay yeu cau dang ky ban hang

            $stmt = $conn->prepare(
                "SELECT id, status
                 FROM seller_requests
                 WHERE user_id = ?
                 FOR UPDATE"
            );

            $stmt->bind_param('i', $targetId);

            $stmt->execute();

            $request = $stmt->get_result()
                            ->fetch_assoc();

            $stmt->close();

            if (!$request ||
                $request['status'] !== 'pending') {

                throw new DomainException(
                    'Yêu cầu đã được xử lý hoặc không tồn tại.'
                );
            }

            // =====================================
            // PHE DUYET NGUOI BAN
            // =====================================

            if ($action === 'approve') {

                if ((int) $target['status'] !== 1) {

                    throw new DomainException(
                        'Không thể duyệt tài khoản đang bị khóa.'
                    );
                }

                // Chuyen Customer thanh Seller

                $stmt = $conn->prepare(
                    "UPDATE users
                     SET role = 'seller'
                     WHERE id = ?
                     AND role = 'customer'
                     AND status = 1"
                );

                $stmt->bind_param(
                    'i',
                    $targetId
                );

                $stmt->execute();

                if ($stmt->affected_rows !== 1) {

                    throw new DomainException(
                        'Không thể cập nhật quyền Seller.'
                    );
                }

                $stmt->close();

                $requestStatus = 'approved';

                $resultMessage =
                    'Đã phê duyệt người bán thành công.';

            // =====================================
            // TU CHOI YEU CAU BAN HANG
            // =====================================

            } else {

                if ($note === '') {

                    throw new DomainException(
                        'Vui lòng nhập lý do từ chối.'
                    );
                }

                $requestStatus = 'rejected';

                $resultMessage =
                    'Đã từ chối yêu cầu bán hàng.';
            }

            $requestId = (int) $request['id'];

            // Luu ket qua xet duyet

            $stmt = $conn->prepare(
                "UPDATE seller_requests

                 SET status = ?,
                     admin_note = ?,
                     reviewed_by = ?,
                     reviewed_at = NOW()

                 WHERE id = ?
                 AND status = 'pending'"
            );

            $stmt->bind_param(
                'ssii',
                $requestStatus,
                $note,
                $adminId,
                $requestId
            );

            $stmt->execute();

            if ($stmt->affected_rows !== 1) {

                throw new DomainException(
                    'Trạng thái yêu cầu đã thay đổi.'
                );
            }

            $stmt->close();
        }

        // Hoan tat Transaction

        $conn->commit();

        $inTransaction = false;

        // Hien thi thong bao

        managerFlash($resultMessage);

        redirect('admin/taikhoan.php');

    // =============================================
    // XU LY NGOAI LE
    // =============================================

    } catch (DomainException $ex) {

        if ($inTransaction) {
            $conn->rollback();
        }

        $error = $ex->getMessage();

    } catch (Throwable $ex) {

        if ($inTransaction) {
            $conn->rollback();
        }

        error_log($ex->getMessage());

        $error = 'Không thể cập nhật tài khoản.';
    }
}

// =============================================
// 3. THONG KE TAI KHOAN
// =============================================

$stats = $conn->query(

    "SELECT

        COUNT(*) AS total,

        SUM(role = 'customer') AS customers,

        SUM(role = 'seller') AS sellers,

        SUM(status = 0) AS locked

     FROM users"

)->fetch_assoc();

// Dem yeu cau dang cho duyet

$pendingCount = $conn->query(

    "SELECT COUNT(*)
     FROM seller_requests
     WHERE status = 'pending'"

)->fetch_row()[0];

// =============================================
// 4. DANH SACH YEU CAU DANG KY BAN HANG
// =============================================

$requests = $conn->query(

    "SELECT
        sr.*,
        u.fullname,
        u.email,
        u.status AS account_status

     FROM seller_requests sr

     JOIN users u
        ON u.id = sr.user_id

     WHERE sr.status = 'pending'

     ORDER BY sr.id ASC

     LIMIT 50"

)->fetch_all(MYSQLI_ASSOC);

// =============================================
// 5. TIM KIEM VA LOC TAI KHOAN
// =============================================

$search = isset($_GET['q']) &&
          is_string($_GET['q'])
    ? trim($_GET['q'])
    : '';

$role = isset($_GET['role']) &&
        is_string($_GET['role'])
    ? $_GET['role']
    : '';

// Kiem tra vai tro hop le

if (!in_array(
    $role,
    ['', 'customer', 'seller', 'admin'],
    true
)) {
    $role = '';
}

$keyword = '%' . $search . '%';

// =============================================
// 6. PHAN TRANG
// =============================================

$page = min(
    100000,
    max(1, (int) ($_GET['page'] ?? 1))
);

$offset = ($page - 1) * 20;

// Lay danh sach tai khoan

$stmt = $conn->prepare(

    "SELECT
        id,
        fullname,
        email,
        role,
        status,
        created_at

     FROM users

     WHERE (fullname LIKE ? OR email LIKE ?)

     AND (? = '' OR role = ?)

     ORDER BY id DESC

     LIMIT 21 OFFSET ?"
);

$stmt->bind_param(
    'ssssi',
    $keyword,
    $keyword,
    $role,
    $role,
    $offset
);

$stmt->execute();

$users = $stmt->get_result()
              ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Kiem tra con trang tiep theo

$hasNext = count($users) > 20;

if ($hasNext) {
    array_pop($users);
}

// Ten hien thi cac vai tro

$roleLabels = [

    'customer' => 'Khách hàng',

    'seller' => 'Người bán',

    'admin' => 'Quản trị viên'

];

// Goi giao dien Header

require __DIR__ . '/../header.php';

?>

<!-- =============================================
     7. CSS BO SUNG
============================================= -->

<style>

    .account-actions {

        display: flex;

        flex-wrap: wrap;

        align-items: center;

        gap: 8px;
    }

    .account-actions form {

        margin: 0;
    }

    .btn-revoke {

        display: inline-flex;

        align-items: center;

        justify-content: center;

        gap: 6px;

        padding: 9px 12px;

        border: none;

        border-radius: 8px;

        background: #fff0d7;

        color: #925b13;

        font-size: 13px;

        font-weight: 600;

        white-space: nowrap;

        cursor: pointer;

        transition: 0.2s;
    }

    .btn-revoke:hover {

        background: #f8dba7;

        color: #78480e;
    }

</style>

<!-- =============================================
     8. GIAO DIEN QUAN LY TAI KHOAN
============================================= -->

<main class="container manage-container">

    <div class="manage-layout">

        <!-- =====================================
             8.1. MENU QUAN TRI
        ===================================== -->

        <aside class="manage-sidebar">

            <div class="manage-brand">

                <i class="fa-solid fa-shield-halved"></i>

                <div>

                    <strong>
                        Admin Center
                    </strong>

                    <small>
                        Quản trị hệ thống
                    </small>

                </div>

            </div>

            <!-- TONG QUAN -->

            <a href="<?= url('admin/index.php') ?>">

                <i class="fa-solid fa-gauge-high"></i>

                Tổng quan

            </a>

            <!-- SAN PHAM -->

            <a href="<?= url('quanlysanpham.php') ?>">

                <i class="fa-solid fa-box"></i>

                Sản phẩm

            </a>

            <!-- DANH MUC -->

            <a href="<?= url('admin/danhmuc.php') ?>">

                <i class="fa-solid fa-layer-group"></i>

                Danh mục

            </a>

            <!-- DON HANG -->

            <a href="<?= url('donhang.php') ?>">

                <i class="fa-solid fa-bag-shopping"></i>

                Đơn hàng

            </a>

            <!-- TAI KHOAN -->

            <a class="active"

               href="<?= url('admin/taikhoan.php') ?>">

                <i class="fa-solid fa-users"></i>

                Tài khoản

            </a>

            <!-- DUYET NGUOI BAN -->

            <a href="#seller-requests">

                <i class="fa-solid fa-store"></i>

                Duyệt người bán

            </a>

            <!-- VOUCHER -->

            <a href="<?= url('admin/voucher.php') ?>">

                <i class="fa-solid fa-ticket"></i>

                Voucher

            </a>

            <!-- THANH TOAN -->

            <a href="<?= url('admin/thanhtoan.php') ?>">

                <i class="fa-solid fa-wallet"></i>

                Thanh toán

            </a>

            <!-- THONG KE -->

            <a href="<?= url('admin/thongke.php') ?>">

                <i class="fa-solid fa-chart-line"></i>

                Thống kê

            </a>

            <!-- QUAY LAI WEBSITE -->

            <a href="<?= url('index.php') ?>">

                <i class="fa-solid fa-arrow-left"></i>

                Về cửa hàng

            </a>

        </aside>

        <!-- =====================================
             8.2. NOI DUNG CHINH
        ===================================== -->

        <div class="manage-content">

            <!-- TIEU DE -->

            <div class="manage-heading">

                <div>

                    <span class="eyebrow">

                        USER MANAGEMENT

                    </span>

                    <h1>

                        Quản lý tài khoản

                    </h1>

                    <p>

                        Quản lý người dùng, xét duyệt
                        và thu hồi quyền bán hàng.

                    </p>

                </div>

            </div>

            <!-- =================================
                 8.3. THE THONG KE
            ================================= -->

            <div class="manage-stats">

                <!-- TONG TAI KHOAN -->

                <div>

                    <i class="fa-solid fa-users"></i>

                    <span>

                        Tổng tài khoản

                    </span>

                    <strong>

                        <?= (int) $stats['total'] ?>

                    </strong>

                </div>

                <!-- KHACH HANG -->

                <div>

                    <i class="fa-solid fa-user"></i>

                    <span>

                        Khách hàng

                    </span>

                    <strong>

                        <?= (int) $stats['customers'] ?>

                    </strong>

                </div>

                <!-- NGUOI BAN -->

                <div>

                    <i class="fa-solid fa-store"></i>

                    <span>

                        Người bán

                    </span>

                    <strong>

                        <?= (int) $stats['sellers'] ?>

                    </strong>

                </div>

                <!-- TAI KHOAN BI KHOA -->

                <div>

                    <i class="fa-solid fa-user-lock"></i>

                    <span>

                        Đã khóa

                    </span>

                    <strong>

                        <?= (int) $stats['locked'] ?>

                    </strong>

                </div>

                <!-- CHO XET DUYET -->

                <div>

                    <i class="fa-regular fa-clock"></i>

                    <span>

                        Chờ xét duyệt

                    </span>

                    <strong>

                        <?= (int) $pendingCount ?>

                    </strong>

                </div>

            </div>

            <!-- =================================
                 8.4. HIEN THI THONG BAO
            ================================= -->

            <?php if ($success): ?>

                <div class="alert alert-success">

                    <i class="fa-solid fa-circle-check"></i>

                    <?= e($success) ?>

                </div>

            <?php endif; ?>

            <?php if ($error): ?>

                <div class="alert alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= e($error) ?>

                </div>

            <?php endif; ?>

            <!-- =================================
                 8.5. XET DUYET NGUOI BAN
            ================================= -->

            <section class="manage-panel"

                     id="seller-requests">

                <h2>

                    Yêu cầu đăng ký bán hàng

                    (<?= (int) $pendingCount ?>)

                </h2>

                <?php if (!$requests): ?>

                    <div class="empty-state">

                        <i class="fa-solid fa-circle-check"></i>

                        <p>

                            Không có yêu cầu chờ xét duyệt.

                        </p>

                    </div>

                <?php endif; ?>

                <!-- DANH SACH YEU CAU -->

                <?php foreach ($requests as $r): ?>

                    <article class="seller-review-card">

                        <!-- TEN CUA HANG -->

                        <h3>

                            <?= e($r['shop_name']) ?>

                        </h3>

                        <!-- HO TEN -->

                        <p>

                            <strong>Người đăng ký:</strong>

                            <?= e($r['fullname']) ?>

                        </p>

                        <!-- EMAIL -->

                        <p>

                            <strong>Email:</strong>

                            <?= e($r['email']) ?>

                        </p>

                        <!-- MO TA CUA HANG -->

                        <p>

                            <strong>Mô tả cửa hàng:</strong>

                            <br>

                            <?= nl2br(
                                e($r['shop_description'])
                            ) ?>

                        </p>

                        <!-- NGAY GUI -->

                        <small>

                            Ngày gửi:

                            <?= e($r['created_at']) ?>

                        </small>

                        <!-- FORM XET DUYET -->

                        <form method="POST">

                            <!-- CSRF TOKEN -->

                            <input type="hidden"

                                   name="csrf_token"

                                   value="<?= e(csrfToken()) ?>">

                            <!-- MA NGUOI DUNG -->

                            <input type="hidden"

                                   name="user_id"

                                   value="<?= (int) $r['user_id'] ?>">

                            <!-- PHAN HOI -->

                            <div class="form-group">

                                <label>

                                    Phản hồi xét duyệt

                                </label>

                                <textarea

                                    name="admin_note"

                                    rows="2"

                                    maxlength="500"

                                    placeholder="Nhập lý do nếu từ chối..."></textarea>

                            </div>

                            <!-- NUT PHE DUYET -->

                            <button

                                type="submit"

                                name="action"

                                value="approve"

                                class="btn btn-primary"

                                <?= (int) $r['account_status'] !== 1
                                    ? 'disabled'
                                    : '' ?>

                                onclick="return confirm(
                                    'Cấp quyền người bán cho tài khoản này?'
                                )">

                                <i class="fa-solid fa-check"></i>

                                Phê duyệt

                            </button>

                            <!-- NUT TU CHOI -->

                            <button

                                type="submit"

                                name="action"

                                value="reject"

                                class="btn btn-danger-outline">

                                <i class="fa-solid fa-xmark"></i>

                                Từ chối

                            </button>

                        </form>

                    </article>

                <?php endforeach; ?>

            </section>

            <!-- =================================
                 8.6. DANH SACH TAI KHOAN
            ================================= -->

            <section class="manage-panel">

                <h2>

                    Danh sách tài khoản

                </h2>

                <!-- FORM TIM KIEM -->

                <form method="GET"

                      class="order-filter">

                    <!-- TIM KIEM HO TEN EMAIL -->

                    <input type="search"

                           name="q"

                           value="<?= e($search) ?>"

                           placeholder="Tìm họ tên hoặc email...">

                    <!-- LOC THEO VAI TRO -->

                    <select name="role">

                        <option value="">

                            Tất cả vai trò

                        </option>

                        <?php foreach (
                            $roleLabels as $key => $label
                        ): ?>

                            <option

                                value="<?= e($key) ?>"

                                <?= $role === $key
                                    ? 'selected'
                                    : '' ?>>

                                <?= e($label) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <!-- NUT TIM KIEM -->

                    <button

                        type="submit"

                        class="btn btn-primary">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        Tìm kiếm

                    </button>

                </form>

                <!-- =================================
                     BANG DANH SACH TAI KHOAN
                ================================= -->

                <div class="table-wrap">

                    <table class="manage-table">

                        <thead>

                            <tr>

                                <th>ID</th>

                                <th>Họ tên</th>

                                <th>Email</th>

                                <th>Vai trò</th>

                                <th>Trạng thái</th>

                                <th>Thao tác</th>

                            </tr>

                        </thead>

                        <tbody>

                        <?php foreach ($users as $u): ?>

                            <tr>

                                <!-- ID -->

                                <td>

                                    <?= (int) $u['id'] ?>

                                </td>

                                <!-- HO TEN -->

                                <td>

                                    <strong>

                                        <?= e($u['fullname']) ?>

                                    </strong>

                                </td>

                                <!-- EMAIL -->

                                <td>

                                    <?= e($u['email']) ?>

                                </td>

                                <!-- VAI TRO -->

                                <td>

                                    <?= e(
                                        $roleLabels[$u['role']]
                                        ?? $u['role']
                                    ) ?>

                                </td>

                                <!-- TRANG THAI -->

                                <td>

                                    <span

                                        class="status-tag
                                            <?= $u['status']
                                                ? 'status-active'
                                                : 'status-hidden' ?>">

                                        <?= $u['status']
                                            ? 'Hoạt động'
                                            : 'Đã khóa' ?>

                                    </span>

                                </td>

                                <!-- CAC THAO TAC -->

                                <td>

                                    <?php if (
                                        $u['role'] !== 'admin'
                                    ): ?>

                                        <div class="account-actions">

                                            <!-- =====================
                                                 KHOA / MO KHOA
                                            ====================== -->

                                            <form method="POST"

                                                  onsubmit="return confirm(
                                                      'Bạn có chắc muốn thay đổi trạng thái tài khoản này?'
                                                  )">

                                                <input

                                                    type="hidden"

                                                    name="csrf_token"

                                                    value="<?= e(csrfToken()) ?>">

                                                <input

                                                    type="hidden"

                                                    name="user_id"

                                                    value="<?= (int) $u['id'] ?>">

                                                <button

                                                    class="action-hide"

                                                    type="submit"

                                                    name="action"

                                                    value="<?= $u['status']
                                                        ? 'lock'
                                                        : 'unlock' ?>">

                                                    <i class="fa-solid
                                                        <?= $u['status']
                                                            ? 'fa-lock'
                                                            : 'fa-lock-open' ?>">
                                                    </i>

                                                    <?= $u['status']
                                                        ? 'Khóa'
                                                        : 'Mở khóa' ?>

                                                </button>

                                            </form>

                                            <!-- =====================
                                                 THU HOI QUYEN SELLER
                                            ====================== -->

                                            <?php if (
                                                $u['role'] === 'seller'
                                            ): ?>

                                                <form method="POST"

                                                      onsubmit="return confirm(
                                                          'Bạn có chắc muốn thu hồi quyền bán hàng và ẩn toàn bộ sản phẩm của tài khoản này?'
                                                      )">

                                                    <!-- CSRF TOKEN -->

                                                    <input

                                                        type="hidden"

                                                        name="csrf_token"

                                                        value="<?= e(csrfToken()) ?>">

                                                    <!-- ID TAI KHOAN -->

                                                    <input

                                                        type="hidden"

                                                        name="user_id"

                                                        value="<?= (int) $u['id'] ?>">

                                                    <!-- NUT THU HOI -->

                                                    <button

                                                        type="submit"

                                                        name="action"

                                                        value="revoke"

                                                        class="btn-revoke">

                                                        <i class="fa-solid fa-user-minus"></i>

                                                        Thu hồi quyền bán

                                                    </button>

                                                </form>

                                            <?php endif; ?>

                                        </div>

                                    <?php else: ?>

                                        <!-- BAO VE ADMIN -->

                                        <small>

                                            <i class="fa-solid fa-shield-halved"></i>

                                            Được bảo vệ

                                        </small>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <!-- KHONG CO KET QUA -->

                        <?php if (!$users): ?>

                            <tr>

                                <td colspan="6"

                                    style="text-align:center;padding:25px;">

                                    Không tìm thấy tài khoản.

                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- =================================
                     8.7. PHAN TRANG
                ================================= -->

                <div class="pagination">

                    <!-- TRANG TRUOC -->

                    <?php if ($page > 1): ?>

                        <a class="btn btn-outline"

                           href="?<?= e(http_build_query([

                               'q' => $search,

                               'role' => $role,

                               'page' => $page - 1

                           ])) ?>">

                            <i class="fa-solid fa-chevron-left"></i>

                            Trang trước

                        </a>

                    <?php endif; ?>

                    <!-- TRANG HIEN TAI -->

                    <span>

                        Trang <?= $page ?>

                    </span>

                    <!-- TRANG TIEP THEO -->

                    <?php if ($hasNext): ?>

                        <a class="btn btn-outline"

                           href="?<?= e(http_build_query([

                               'q' => $search,

                               'role' => $role,

                               'page' => $page + 1

                           ])) ?>">

                            Trang sau

                            <i class="fa-solid fa-chevron-right"></i>

                        </a>

                    <?php endif; ?>

                </div>

            </section>

        </div>

    </div>

</main>

<!-- GOI FOOTER -->

<?php require __DIR__ . '/../footer.php'; ?>