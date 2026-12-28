<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

$pageTitle = $pageTitle ?? 'Trang chủ';

$headerUser = currentUser();

$headerRole = $headerUser['role'] ?? 'guest';

$isSeller = $headerRole === 'seller';

$isAdmin = $headerRole === 'admin';

// ========================================
// 1. HO TRO GIAO DIEN
// ========================================

// Them phien ban vao CSS, JS de trinh duyet khong dung ban cu
function assetUrl($path)
{
    $time = @filemtime(ROOT . '/' . $path);

    return url($path) . '?v=' . (int) $time;
}

// Trang quan ly cua Seller, Admin: co menu ben trai.
// Trang mua hang va dang nhap: dung thanh tim kiem lon.
function isManagePage()
{
    $role = currentUser()['role'] ?? '';

    // Nguoi ban di mua hang thi dung giao dien mua hang nhu khach,
    // chi kenh nguoi ban va quan ly san pham co menu ben trai
    if ($role === 'seller') {

        $path = $_SERVER['SCRIPT_NAME'] ?? '';

        return strpos($path, url('frontend/seller/')) === 0
            || $path === url('frontend/products/quanlysanpham.php');
    }

    if ($role !== 'admin') {
        return false;
    }

    $shopPages = [
        'index.php',
        'frontend/products/chitiet.php',
        'frontend/products/cuahang.php',
        'frontend/shopping/chinhsach.php'
    ];

    return !in_array(
        $_SERVER['SCRIPT_NAME'] ?? '',
        array_map('url', $shopPages),
        true
    );
}

// Tim muc menu khop nhat voi trang dang mo
function currentMenu(array $groups)
{
    $best = '';
    $bestScore = -1;

    foreach ($groups as [$title, $items]) {
        foreach ($items as [$path, $label]) {

            if (($_SERVER['SCRIPT_NAME'] ?? '') !== url(strtok($path, '?#'))) {
                continue;
            }

            parse_str(
                (string) parse_url(url($path), PHP_URL_QUERY),
                $wanted
            );

            // Moi dieu kien cua muc menu phai co tren duong dan
            if (array_intersect_assoc(
                $wanted,
                array_filter($_GET, 'is_string')
            ) != $wanted || strpos($path, '#') !== false) {
                continue;
            }

            if (count($wanted) > $bestScore) {
                $best = $path;
                $bestScore = count($wanted);
            }
        }
    }

    return $best;
}

// ========================================
// 1B. THONG BAO: lay tu don hang, thanh toan, yeu cau, danh gia
// Moi dong: [thoi gian, noi dung, duong dan]
// ========================================

function headerNotices($user)
{
    $id = (int) $user['id'];
    $list = [];

    if (canShop($user)) {

        // Cac buoc xu ly don hang
        $texts = [
            'confirmed' => 'đã được xác nhận',
            'shipping' => 'đang được giao',
            'completed' => 'đã giao tới bạn. Hãy bấm “Đã nhận được hàng”',
            'cancelled' => 'đã hủy'
        ];

        foreach (dbAll(
            "SELECT f.status, f.updated_at AS at, o.id, o.order_code
             FROM order_fulfilments f JOIN orders o ON o.id = f.order_id
             WHERE o.user_id = ? AND f.received_at IS NULL
             AND f.status <> 'pending'
             ORDER BY f.updated_at DESC LIMIT 8", [$id]
        ) as $n) {
            $list[] = [
                $n['at'],
                'Đơn ' . $n['order_code'] . ' ' . ($texts[$n['status']] ?? $n['status']),
                'frontend/shopping/donhang.php?id=' . $n['id']
            ];
        }

        foreach (dbAll(
            "SELECT p.paid_at AS at, p.amount, o.id, o.order_code
             FROM payments p JOIN orders o ON o.id = p.order_id
             WHERE o.user_id = ? AND p.status = 'paid' AND p.paid_at IS NOT NULL
             ORDER BY p.paid_at DESC LIMIT 5", [$id]
        ) as $n) {
            $list[] = [
                $n['at'],
                'Đã thanh toán ' . money($n['amount']) . ' cho đơn ' . $n['order_code'],
                'frontend/shopping/donhang.php?id=' . $n['id']
            ];
        }

        // Thoi diem xu ly yeu cau lay tu nhat ky
        foreach (dbAll(
            "SELECT r.type, r.status, o.order_code,
                    COALESCE((SELECT MAX(l.created_at) FROM audit_logs l
                        WHERE l.target = CONCAT('request#', r.id)),
                        r.created_at) AS at
             FROM support_requests r LEFT JOIN orders o ON o.id = r.order_id
             WHERE r.user_id = ? AND r.status <> 'pending'
             ORDER BY r.id DESC LIMIT 5", [$id]
        ) as $n) {
            $list[] = [
                $n['at'],
                trim(requestTypeText($n['type']) . ' ' . $n['order_code'])
                    . ': ' . requestStatusText($n['status']),
                'frontend/shopping/yeucau.php'
            ];
        }

        foreach (dbAll(
            "SELECT r.replied_at AS at, p.id, p.name
             FROM reviews r JOIN products p ON p.id = r.product_id
             WHERE r.user_id = ? AND r.reply IS NOT NULL
             AND r.replied_at IS NOT NULL AND r.status = 'visible'
             ORDER BY r.replied_at DESC LIMIT 5", [$id]
        ) as $n) {
            $list[] = [
                $n['at'],
                'Người bán đã trả lời đánh giá: ' . $n['name'],
                'frontend/products/chitiet.php?id=' . $n['id']
            ];
        }

    }

    if ($user['role'] === 'seller') {

        foreach (dbAll(
            "SELECT o.created_at AS at, o.id, o.order_code
             FROM order_fulfilments f JOIN orders o ON o.id = f.order_id
             WHERE f.seller_id = ? AND f.status = 'pending'
             AND (o.payment_method = 'cod' OR o.payment_status = 'paid')
             ORDER BY o.id DESC LIMIT 8", [$id]
        ) as $n) {
            $list[] = [
                $n['at'],
                'Đơn mới ' . $n['order_code'] . ' chờ xác nhận',
                'frontend/seller/donhang.php?id=' . $n['id']
            ];
        }

        foreach (dbAll(
            "SELECT r.created_at AS at, r.rating, p.name
             FROM reviews r JOIN products p ON p.id = r.product_id
             WHERE p.seller_id = ? AND r.reply IS NULL AND r.status = 'visible'
             ORDER BY r.id DESC LIMIT 5", [$id]
        ) as $n) {
            $list[] = [
                $n['at'],
                'Đánh giá mới ' . (int) $n['rating'] . ' sao: ' . $n['name'],
                'frontend/seller/danhgia.php'
            ];
        }

    } elseif ($user['role'] === 'admin') {

        foreach (dbAll(
            "(SELECT created_at AS at, CONCAT('Đăng ký bán hàng: ', shop_name) AS text,
                'frontend/admin/nguoiban.php' AS path
              FROM seller_requests WHERE status = 'pending' ORDER BY id DESC LIMIT 5)
             UNION ALL
             (SELECT r.created_at, IF(o.id IS NULL, CONCAT('Cần hỗ trợ: ', r.type),
                    CONCAT('Yêu cầu hỗ trợ cho đơn ', o.order_code)),
                CONCAT('frontend/admin/yeucau.php?q=', COALESCE(o.order_code, ''))
              FROM support_requests r LEFT JOIN orders o ON o.id = r.order_id
              WHERE r.status = 'pending' ORDER BY r.id DESC LIMIT 5)
             UNION ALL
             (SELECT created_at, CONCAT('Đánh giá bị báo cáo: ', reason),
                'frontend/admin/danhgia.php?filter=reported'
              FROM review_reports WHERE status = 'open' ORDER BY id DESC LIMIT 5)
             UNION ALL
             (SELECT r.created_at, CONCAT('Xin đặt lại mật khẩu: ', u.email),
                CONCAT('frontend/admin/taikhoan.php?id=', u.id)
              FROM password_resets r JOIN users u ON u.id = r.user_id
              WHERE r.status = 'requested' ORDER BY r.id DESC LIMIT 5)"
        ) as $n) {
            $list[] = [$n['at'], $n['text'], $n['path']];
        }
    }

    usort($list, function ($a, $b) {
        return strcmp($b[0], $a[0]);
    });

    return array_slice($list, 0, 8);
}

// In nut chuong va danh sach thong bao
function printNoticeMenu($user)
{
    $list = $user ? headerNotices($user) : [];

    // Lan cuoi mo chuong, ghi trong cookie cua trinh duyet
    $cookie = 'thongbao_' . (int) ($user['id'] ?? 0);
    $seen = $_COOKIE[$cookie] ?? '';
    $seen = is_string($seen) ? $seen : '';

    $unread = count(array_filter($list, function ($n) use ($seen) {
        return strcmp($n[0], $seen) > 0;
    }));
    ?>

    <details class="top-menu notice-menu"
             data-cookie="<?= e($cookie) ?>"
             data-latest="<?= e($list[0][0] ?? '') ?>">

        <summary aria-label="Thông báo">
            <i class="fa-regular fa-bell"></i>
            <span class="top-label">Thông báo</span>
            <?php if ($unread > 0): ?>
                <b class="notice-count"><?= $unread ?></b>
            <?php endif; ?>
        </summary>

        <div class="top-panel">

            <strong>Thông báo mới nhận</strong>

            <?php foreach ($list as [$at, $text, $path]): ?>
                <a href="<?= e(url($path)) ?>"
                   class="<?= strcmp($at, $seen) > 0 ? 'is-new' : '' ?>">
                    <span><?= e($text) ?></span>
                    <small><?= e(date('H:i d/m/Y', strtotime($at))) ?></small>
                </a>
            <?php endforeach; ?>

            <?php if (!$user): ?>
                <a href="<?= e(url('frontend/dang_nhap/login.php')) ?>">
                    Đăng nhập để xem thông báo</a>
            <?php elseif (!$list): ?>
                <p>Chưa có thông báo nào.</p>
            <?php endif; ?>

        </div>

    </details>

    <?php
}

// ========================================
// ANH SAN PHAM NHO TRONG BANG DON HANG
// ========================================

// San pham cua nhieu don, gom theo ma don. Seller chi lay hang cua minh.
function orderProducts(array $orderIds, $sellerId = 0)
{
    $found = [];

    if ($orderIds) {

        $marks = implode(',', array_fill(0, count($orderIds), '?'));

        foreach (dbAll(
            "SELECT order_id, product_name, image FROM order_items
             WHERE order_id IN ($marks) AND (? = 0 OR seller_id = ?) ORDER BY id",
            array_merge(array_map('intval', $orderIds), [$sellerId, $sellerId])
        ) as $item) {
            $found[$item['order_id']][] = $item;
        }
    }

    return $found;
}

// O dau tien cua bang: anh, ten san pham va ma don
function printOrderProduct(array $items, $code)
{
    $image = productImage($items[0]['image'] ?? '');
    ?>
    <div class="table-product order-product">
        <?php if ($image): ?>
            <img src="<?= e($image) ?>" alt="">
        <?php else: ?>
            <span class="no-photo"><i class="fa-regular fa-image"></i></span>
        <?php endif; ?>
        <div>
            <strong><?= e($items[0]['product_name'] ?? 'Sản phẩm') ?></strong>
            <?php if (count($items) > 1): ?>
                <small>và <?= count($items) - 1 ?> sản phẩm khác</small>
            <?php endif; ?>
            <small><?= e($code) ?></small>
        </div>
    </div>
    <?php
}

// ========================================
// 2. MENU BEN TRAI CUA NGUOI BAN VA ADMIN
// Moi nhom: [ten nhom, [[duong dan, ten muc, bieu tuong], ...]]
// ========================================

if ($isSeller) {

    $menuTitle = 'Kênh người bán';
    $menuHome = 'frontend/seller/index.php';

    $menuGroups = [

        ['Quản lý đơn hàng', [
            ['frontend/seller/donhang.php', 'Tất cả đơn', 'fa-receipt'],
            ['frontend/seller/donhang.php?status=pending', 'Chờ xác nhận', 'fa-hourglass-half'],
            ['frontend/seller/donhang.php?status=confirmed', 'Chờ bàn giao', 'fa-box'],
            ['frontend/seller/donhang.php?status=shipping', 'Đang giao hàng', 'fa-truck']
        ]],

        ['Quản lý sản phẩm', [
            ['frontend/products/quanlysanpham.php', 'Tất cả sản phẩm', 'fa-boxes-stacked'],
            ['frontend/products/quanlysanpham.php#product-form', 'Thêm sản phẩm', 'fa-circle-plus'],
            ['frontend/products/quanlysanpham.php?approval=pending', 'Chờ duyệt', 'fa-clipboard-check'],
            ['frontend/products/quanlysanpham.php?trang=tonkho', 'Tồn kho', 'fa-warehouse']
        ]],

        ['Kênh marketing', [
            ['frontend/seller/khuyenmai.php', 'Mã giảm giá', 'fa-ticket'],
            ['frontend/seller/danhgia.php', 'Đánh giá của khách', 'fa-star']
        ]],

        ['Tài chính', [
            ['frontend/seller/index.php?trang=thongke', 'Doanh thu', 'fa-chart-line']
        ]],

        ['Quản lý cửa hàng', [
            ['frontend/seller/cuahang.php', 'Cài đặt cửa hàng', 'fa-gear'],
            ['frontend/account/taikhoan.php', 'Tài khoản', 'fa-user']
        ]]
    ];

} elseif ($isAdmin) {

    $menuTitle = 'Quản trị hệ thống';
    $menuHome = 'frontend/admin/index.php';

    $menuGroups = [

        ['Quản lý đơn hàng', [
            ['frontend/shopping/donhang.php', 'Tất cả đơn', 'fa-receipt'],
            ['frontend/admin/yeucau.php', 'Yêu cầu hỗ trợ', 'fa-headset'],
            ['frontend/admin/thanhtoan.php', 'Thanh toán', 'fa-credit-card']
        ]],

        ['Quản lý sản phẩm', [
            ['frontend/products/quanlysanpham.php', 'Tất cả sản phẩm', 'fa-boxes-stacked'],
            ['frontend/products/quanlysanpham.php#product-form', 'Thêm sản phẩm', 'fa-circle-plus'],
            ['frontend/products/quanlysanpham.php?approval=pending', 'Chờ duyệt', 'fa-clipboard-check'],
            ['frontend/admin/danhmuc.php', 'Danh mục', 'fa-layer-group']
        ]],

        ['Người dùng', [
            ['frontend/admin/taikhoan.php', 'Tài khoản', 'fa-user'],
            ['frontend/admin/nguoiban.php', 'Người bán', 'fa-store']
        ]],

        ['Kênh marketing', [
            ['frontend/admin/voucher.php', 'Voucher', 'fa-ticket'],
            ['frontend/admin/danhgia.php', 'Đánh giá', 'fa-star']
        ]],

        ['Hệ thống', [
            ['frontend/admin/index.php?trang=thongke', 'Thống kê', 'fa-chart-line'],
            ['frontend/admin/cauhinh.php', 'Cấu hình', 'fa-gear'],
            ['frontend/admin/cauhinh.php?trang=nhatky', 'Nhật ký', 'fa-clock-rotate-left']
        ]]
    ];
}

// Ten tren logo: lay tu Admin > Cau hinh > Ten website
$siteName = setting('site_name', 'qlbanhang');
$longName = mb_strlen($siteName) > 11 ? ' is-long' : '';

$managePage = isManagePage();

// So viec dang cho, hien canh muc menu
$menuCounts = [];

if ($managePage && $isAdmin) {

    $menuCounts = [
        'frontend/admin/yeucau.php' => dbVal(
            "SELECT COUNT(*) FROM support_requests WHERE status IN ('pending', 'approved')"),
        'frontend/products/quanlysanpham.php?approval=pending' => dbVal(
            "SELECT COUNT(*) FROM products WHERE approval = 'pending'"),
        'frontend/admin/nguoiban.php' => dbVal(
            "SELECT COUNT(*) FROM seller_requests WHERE status = 'pending'"),
        'frontend/admin/danhgia.php' => dbVal(
            "SELECT COUNT(*) FROM review_reports WHERE status = 'open'")
    ];

} elseif ($managePage) {

    $menuCounts = [
        'frontend/seller/donhang.php?status=pending' => dbVal(
            "SELECT COUNT(*) FROM order_fulfilments f JOIN orders o ON o.id = f.order_id
             WHERE f.seller_id = ? AND f.status = 'pending'
             AND (o.payment_method = 'cod' OR o.payment_status = 'paid')",
            [(int) $headerUser['id']]),
        'frontend/seller/donhang.php?status=confirmed' => dbVal(
            "SELECT COUNT(*) FROM order_fulfilments WHERE seller_id = ? AND status = 'confirmed'",
            [(int) $headerUser['id']])
    ];
}

// Ngon ngu cua trang mua hang. Trang quan ly luon dung tieng Viet.
$english = !$managePage && ($_COOKIE['ngonngu'] ?? '') === 'en';

// Danh muc cha hien duoi o tim kiem
$quickLinks = $managePage ? [] : dbAll(
    "SELECT id, name FROM categories
     WHERE status = 1 AND parent_id IS NULL ORDER BY id LIMIT 8"
);

?>

<!DOCTYPE html>

<html lang="<?= $english ? 'en' : 'vi' ?>">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($pageTitle) ?> | <?= e($siteName) ?>
    </title>

    <!-- BIEU TUONG FONT AWESOME -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <!-- CSS CUA WEBSITE -->

    <link rel="stylesheet"
          href="<?= e(assetUrl('frontend/css/style.css')) ?>">

    <?php if ($english): ?>
        <!-- BAN DICH TIENG ANH -->
        <script src="<?= e(assetUrl('frontend/js/english.js')) ?>"></script>
    <?php endif; ?>

</head>

<body class="<?= $managePage ? 'has-sidebar' : 'is-shop-page' ?>">

<?php if ($managePage): ?>

<!-- ========================================
     3. THANH TREN CUA KENH QUAN LY
======================================== -->

<header class="manage-bar">

    <button type="button" class="menu-toggle"
            data-toggle="sideMenu"
            aria-expanded="false"
            aria-controls="sideMenu"
            aria-label="Mở menu quản lý">
        <i class="fa-solid fa-bars"></i>
    </button>

    <a href="<?= e(url($menuHome)) ?>" class="logo">
        <span class="logo-icon"><i class="fa-solid fa-bag-shopping"></i></span>
        <span class="logo-name<?= $longName ?>"><?= e($siteName) ?><span class="accent">.</span></span>
    </a>

    <span class="manage-bar-title"><?= e($menuTitle) ?></span>

    <form method="GET" class="manage-find" role="search"
          action="<?= e(url('frontend/products/quanlysanpham.php')) ?>">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="search" name="q" placeholder="Tìm sản phẩm theo tên hoặc mã"
               aria-label="Tìm sản phẩm">
    </form>

    <div class="manage-bar-links">

        <?php printNoticeMenu($headerUser); ?>

        <a href="<?= e(url('index.php')) ?>">
            <i class="fa-solid fa-house"></i>
            <span>Trang bán hàng</span>
        </a>

        <a href="<?= e(url('frontend/account/taikhoan.php')) ?>">
            <b class="avatar"><?= e(mb_strtoupper(mb_substr($headerUser['fullname'], 0, 1))) ?></b>
            <span><?= e($headerUser['fullname']) ?>
                <?php $roleName = $isAdmin ? 'Quản trị viên' : 'Người bán'; ?>
                <?php if ($headerUser['fullname'] !== $roleName): ?>
                    <small><?= $roleName ?></small>
                <?php endif; ?></span>
        </a>

        <form method="POST"
              action="<?= e(url('frontend/dang_nhap/logout.php')) ?>">
            <input type="hidden" name="csrf_token"
                   value="<?= e(csrfToken()) ?>">
            <button type="submit">
                <i class="fa-solid fa-arrow-right-from-bracket"></i>
                <span>Đăng xuất</span>
            </button>
        </form>

    </div>

</header>

<!-- ========================================
     4. MENU NHOM BEN TRAI
======================================== -->

<?php $activeMenu = currentMenu(array_merge(
    [['', [[$menuHome, '']]]],
    $menuGroups
)); ?>

<nav class="side-menu" id="sideMenu" aria-label="Menu quản lý">

    <a href="<?= e(url($menuHome)) ?>" class="logo side-logo">
        <span class="logo-icon"><i class="fa-solid fa-bag-shopping"></i></span>
        <span class="logo-name<?= $longName ?>"><?= e($siteName) ?><span class="accent">.</span></span>
    </a>

    <a href="<?= e(url($menuHome)) ?>"
       class="side-home <?= $activeMenu === $menuHome ? 'is-active' : '' ?>">
        <i class="fa-solid fa-house"></i>
        Tổng quan
    </a>

    <?php foreach ($menuGroups as [$groupTitle, $items]): ?>

        <details open>

            <summary><?= e($groupTitle) ?></summary>

            <?php foreach ($items as [$path, $label, $icon]): ?>

                <a href="<?= e(url($path)) ?>"
                   class="<?= $activeMenu === $path ? 'is-active' : '' ?>"
                   <?= $activeMenu === $path ? 'aria-current="page"' : '' ?>>
                    <i class="fa-solid <?= $icon ?>"></i>
                    <?= e($label) ?>
                    <?php if (!empty($menuCounts[$path])): ?>
                        <b><?= (int) $menuCounts[$path] ?></b>
                    <?php endif; ?>
                </a>

            <?php endforeach; ?>

        </details>

    <?php endforeach; ?>

</nav>

<?php else: ?>

<!-- ========================================
     5. DAU TRANG MUA HANG
======================================== -->

<header class="shop-header">

    <!-- DONG LIEN KET NHO TREN CUNG -->

    <div class="container shop-top">

        <div>

            <?php if ($isSeller || $isAdmin): ?>

                <a href="<?= e(url($menuHome)) ?>"><?= e($menuTitle) ?></a>

            <?php else: ?>

                <a href="<?= e(url('frontend/account/dangkybanhang.php')) ?>">
                    Trở thành người bán
                </a>

            <?php endif; ?>

            <a href="<?= e(url('index.php?sale=1')) ?>">Khuyến mãi</a>

        </div>

        <div>

            <?php printNoticeMenu($headerUser); ?>

            <a href="<?= e(url($isAdmin ? 'frontend/admin/yeucau.php' : 'frontend/shopping/yeucau.php?hotro=1')) ?>"
               aria-label="Hỗ trợ">
                <i class="fa-regular fa-circle-question"></i>
                <span class="top-label">Hỗ trợ</span>
            </a>

            <!-- DOI NGON NGU -->

            <details class="top-menu">

                <summary aria-label="Ngôn ngữ">
                    <i class="fa-solid fa-globe"></i>
                    <span class="top-label" translate="no"><?= $english
                        ? 'English' : 'Tiếng Việt' ?></span>
                    <i class="fa-solid fa-chevron-down"></i>
                </summary>

                <div class="top-panel lang-panel" translate="no">
                    <button type="button" data-lang="vi"
                            class="<?= $english ? '' : 'is-active' ?>">Tiếng Việt</button>
                    <button type="button" data-lang="en"
                            class="<?= $english ? 'is-active' : '' ?>">English</button>
                </div>

            </details>

            <?php if ($headerUser): ?>

                <a href="<?= e(url('frontend/account/taikhoan.php')) ?>">
                    <i class="fa-regular fa-circle-user"></i>
                    <?= e($headerUser['fullname']) ?>
                </a>

                <form method="POST"
                      action="<?= e(url('frontend/dang_nhap/logout.php')) ?>">
                    <input type="hidden" name="csrf_token"
                           value="<?= e(csrfToken()) ?>">
                    <button type="submit">Đăng xuất</button>
                </form>

            <?php else: ?>

                <a href="<?= e(url('frontend/dang_nhap/register.php')) ?>">
                    Đăng ký
                </a>

                <a href="<?= e(url('frontend/dang_nhap/login.php')) ?>">
                    Đăng nhập
                </a>

            <?php endif; ?>

        </div>

    </div>

    <!-- LOGO, TIM KIEM, GIO HANG -->

    <div class="container shop-main">

        <a href="<?= e(url()) ?>" class="logo">
            <span class="logo-icon"><i class="fa-solid fa-bag-shopping"></i></span>
            <span class="logo-name<?= $longName ?>"><?= e($siteName) ?><span class="accent">.</span></span>
        </a>

        <div class="shop-search">

            <form class="search-form" method="GET"
                  action="<?= e(url('index.php')) ?>">

                <input type="search" name="q"
                       value="<?= e($q ?? '') ?>"
                       placeholder="Bạn đang tìm sản phẩm gì?"
                       aria-label="Tìm kiếm sản phẩm">

                <button type="submit" aria-label="Tìm kiếm">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </button>

            </form>

            <div class="quick-links">
                <a href="<?= e(url('index.php')) ?>">Trang chủ</a>
                <?php foreach ($quickLinks as $link): ?>
                    <a href="<?= e(url('index.php?category=' . $link['id'])) ?>">
                        <?= e($link['name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>

        </div>

        <!-- TREN DIEN THOAI, CAC NUT NAY THANH THANH DUOI MAN HINH -->

        <div class="header-actions">

            <a href="<?= e(url()) ?>" class="only-mobile">
                <i class="fa-solid fa-house"></i>
                <span>Trang chủ</span>
            </a>

            <?php if (canShop($headerUser)): ?>

                <a href="<?= e(url('frontend/products/yeuthich.php')) ?>">
                    <i class="fa-regular fa-heart"></i>
                    <span>Yêu thích</span>
                </a>

                <a href="<?= e(url('frontend/shopping/donhang.php')) ?>">
                    <i class="fa-solid fa-box-open"></i>
                    <span>Đơn hàng</span>
                </a>

            <?php endif; ?>

            <?php if (!$isAdmin): ?>

                <a href="<?= e(url('frontend/shopping/giohang.php')) ?>">
                    <span class="cart-icon-wrap">
                        <i class="fa-solid fa-cart-shopping"></i>
                        <?php if ($headerUser): ?>
                            <b class="cart-count"><?= cartCount(
                                (int) $headerUser['id']
                            ) ?></b>
                        <?php endif; ?>
                    </span>
                    <span>Giỏ hàng</span>
                </a>

            <?php endif; ?>

            <a class="only-mobile"
               href="<?= e(url($headerUser
                   ? ($isAdmin ? $menuHome : 'frontend/account/taikhoan.php')
                   : 'frontend/dang_nhap/login.php')) ?>">
                <i class="fa-regular fa-circle-user"></i>
                <span><?= $headerUser
                    ? ($isAdmin ? 'Quản lý' : 'Tài khoản')
                    : 'Đăng nhập' ?></span>
            </a>

        </div>

    </div>

</header>

<?php endif; ?>