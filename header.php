<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

$pageTitle = $pageTitle ?? 'Trang chủ';

$headerUser = currentUser();

$headerRole = $headerUser['role'] ?? 'guest';

$isSeller = $headerRole === 'seller';

$isAdmin = $headerRole === 'admin';

// ========================================
// 1. MENU NGUOI BAN
// ========================================

if ($isSeller) {

    $menuTitle = 'Kênh người bán';

    $menuIcon = 'fa-store';

    $menuHome = 'frontend/seller/index.php';

    $menuItems = [

        [
            'frontend/seller/index.php',
            'Tổng quan',
            'fa-gauge-high'
        ],

        ['frontend/products/quanlysanpham.php', 'Sản phẩm', 'fa-box'],
        ['frontend/seller/donhang.php', 'Đơn hàng', 'fa-receipt'],
        ['frontend/products/quanlysanpham.php?trang=tonkho', 'Tồn kho', 'fa-warehouse'],
        ['frontend/seller/khuyenmai.php', 'Khuyến mãi', 'fa-ticket'],
        ['frontend/seller/danhgia.php', 'Đánh giá', 'fa-star'],
        ['frontend/seller/index.php?trang=thongke', 'Doanh thu', 'fa-chart-line'],
        ['frontend/seller/cuahang.php', 'Cài đặt cửa hàng', 'fa-gear'],
        ['index.php', 'Xem trang bán hàng', 'fa-house']

    ];

// ========================================
// 2. MENU QUAN TRI VIEN
// ========================================

} elseif ($isAdmin) {

    $menuTitle = 'Quản trị hệ thống';

    $menuIcon = 'fa-shield-halved';

    $menuHome = 'frontend/admin/index.php';

    $menuItems = [

        [
            'frontend/admin/index.php',
            'Tổng quan',
            'fa-gauge-high'
        ],

        ['frontend/admin/taikhoan.php', 'Người dùng', 'fa-users'],
        ['frontend/admin/nguoiban.php', 'Người bán', 'fa-store'],
        ['frontend/products/quanlysanpham.php', 'Sản phẩm', 'fa-box'],
        ['frontend/admin/danhmuc.php', 'Danh mục', 'fa-layer-group'],
        ['frontend/shopping/donhang.php', 'Đơn hàng', 'fa-receipt'],
        ['frontend/admin/yeucau.php', 'Yêu cầu hỗ trợ', 'fa-headset'],
        ['frontend/admin/thanhtoan.php', 'Thanh toán', 'fa-wallet'],
        ['frontend/admin/voucher.php', 'Voucher', 'fa-ticket'],
        ['frontend/admin/danhgia.php', 'Đánh giá', 'fa-star'],
        ['frontend/admin/index.php?trang=thongke', 'Thống kê', 'fa-chart-line'],
        ['frontend/admin/cauhinh.php', 'Cấu hình', 'fa-gear'],
        ['frontend/admin/cauhinh.php?trang=nhatky', 'Nhật ký', 'fa-clock-rotate-left'],
        ['index.php', 'Xem trang bán hàng', 'fa-house']

    ];

// ========================================
// 3. MENU KHACH HANG
// ========================================

} else {

    $menuTitle = 'Danh mục sản phẩm';

    $menuIcon = 'fa-bars';

    $menuHome = 'index.php#categories';

    $menuItems = [

        [
            'index.php',
            'Trang chủ',
            ''
        ],

        [
            'index.php#products',
            'Sản phẩm',
            ''
        ],

        [
            'index.php?featured=1#products',
            'Bộ sưu tập',
            ''
        ],

        [
            'index.php?sale=1#products',
            'Khuyến mãi',
            ''
        ]

    ];
}

// ========================================
// 4. HO TRO GIAO DIEN
// ========================================

// Them phien ban vao CSS de trinh duyet khong dung ban cu
function assetUrl($path)
{
    $time = @filemtime(ROOT . '/' . $path);

    return url($path) . '?v=' . (int) $time;
}

// Danh dau muc menu cua trang dang mo
function activeClass($path)
{
    $current = $_SERVER['SCRIPT_NAME'] ?? '';

    if ($current !== url(strtok($path, '?#'))) {
        return '';
    }

    $fragmentless = explode('#', $path)[0];

    parse_str(
        (string) parse_url($fragmentless, PHP_URL_QUERY),
        $wanted
    );

    // Muc "San pham" chi la vi tri tren trang chu
    if (!$wanted && strpos($path, '#') !== false) {
        return '';
    }

    $filters = array_filter(
        array_intersect_key(
            $_GET,
            ['featured' => 1, 'sale' => 1, 'trang' => 1]
        )
    );

    return $wanted == $filters ? 'is-active' : '';
}

?>

<!DOCTYPE html>

<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($pageTitle) ?> | <?= e(setting('site_name', 'qlbanhang')) ?>
    </title>

    <!-- BIEU TUONG FONT AWESOME -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <!-- CSS CUA WEBSITE -->

    <link rel="stylesheet"
          href="<?= e(assetUrl('frontend/css/style.css')) ?>">

</head>

<body>

<!-- ========================================
     5. HEADER CHINH
======================================== -->

<header class="header
    <?= $isSeller || $isAdmin ? '' : 'is-shop' ?>">

    <div class="container header-inner">

        <!-- LOGO -->

        <a href="<?= e(url(
            $isSeller || $isAdmin
                ? $menuHome
                : ''
        )) ?>"

           class="logo">

            <span class="logo-icon">

                <i class="fa-solid fa-bag-shopping"></i>

            </span>

            <span>

                qlbanhang<span class="accent">.</span>

            </span>

        </a>

        <!-- ========================================
             6. TIM KIEM VA TIEU DE THEO VAI TRO
        ======================================== -->

        <?php if ($isSeller || $isAdmin): ?>

            <!-- TIEU DE TRANG QUAN LY -->

            <div class="role-heading">

                <i class="fa-solid <?= e($menuIcon) ?>"></i>

                <span>

                    <?= $isSeller
                        ? 'Trung tâm quản lý người bán'
                        : 'Trung tâm quản trị hệ thống' ?>

                </span>

            </div>

        <?php else: ?>

            <!-- TIM KIEM SAN PHAM -->

            <form class="search-form"

                  action="<?= e(url('index.php')) ?>"

                  method="GET">

                <i class="fa-solid fa-magnifying-glass"></i>

                <input type="search"

                       name="q"

                       value="<?= e($q ?? '') ?>"

                       placeholder="Bạn đang tìm sản phẩm gì?"

                       aria-label="Tìm kiếm sản phẩm">

                <button type="submit">

                    Tìm kiếm

                </button>

            </form>

        <?php endif; ?>

        <!-- ========================================
             7. CAC CHUC NANG TAI KHOAN
        ======================================== -->

        <div class="header-actions">

            <?php if ($headerUser): ?>

                <!-- =================================
                     KHACH HANG
                ================================== -->

                <?php if ($headerRole === 'customer'): ?>

                    <!-- YEU THICH -->

                    <a href="<?= e(url('frontend/products/yeuthich.php')) ?>"
                       class="<?= activeClass('frontend/products/yeuthich.php') ?>">

                        <i class="fa-regular fa-heart"></i>

                        <span>Yêu thích</span>

                    </a>

                    <!-- GIO HANG -->

                    <a href="<?= e(url('frontend/shopping/giohang.php')) ?>"

                       class="header-cart <?= activeClass('frontend/shopping/giohang.php') ?>">

                        <div class="cart-icon-wrap">

                            <i class="fa-solid fa-cart-shopping"></i>

                            <span class="cart-count">

                                <?= cartCount(
                                    (int) $headerUser['id']
                                ) ?>

                            </span>

                        </div>

                        <span>Giỏ hàng</span>

                    </a>

                    <!-- DON HANG -->

                    <a href="<?= e(url('frontend/shopping/donhang.php')) ?>"
                       class="<?= activeClass('frontend/shopping/donhang.php') ?>">

                        <i class="fa-solid fa-box-open"></i>

                        <span>Đơn hàng</span>

                    </a>

                <!-- =================================
                     NGUOI BAN
                ================================== -->

                <?php elseif ($isSeller): ?>

                    <a href="<?= e(
                        url('frontend/seller/index.php')
                    ) ?>">

                        <i class="fa-solid fa-store"></i>

                        <span>Người bán</span>

                    </a>

                <!-- =================================
                     QUAN TRI VIEN
                ================================== -->

                <?php elseif ($isAdmin): ?>

                    <a href="<?= e(
                        url('frontend/admin/index.php')
                    ) ?>">

                        <i class="fa-solid fa-gauge-high"></i>

                        <span>Quản trị</span>

                    </a>

                <?php endif; ?>

                <!-- TAI KHOAN CA NHAN -->

                <a href="<?= e(url('frontend/account/taikhoan.php')) ?>"
                   class="<?= activeClass('frontend/account/taikhoan.php') ?>">

                    <i class="fa-regular fa-circle-user"></i>

                    <span>Tài khoản</span>

                </a>

                <!-- DANG XUAT -->

                <form method="POST"

                      action="<?= e(url('frontend/dang_nhap/logout.php')) ?>"

                      class="logout-form">

                    <input type="hidden"

                           name="csrf_token"

                           value="<?= e(csrfToken()) ?>">

                    <button type="submit">

                        <i class="fa-solid fa-arrow-right-from-bracket"></i>

                        <span>Đăng xuất</span>

                    </button>

                </form>

            <?php else: ?>

                <!-- =================================
                     KHACH CHUA DANG NHAP
                ================================== -->

                <a href="<?= e(url('frontend/dang_nhap/login.php')) ?>">

                    <i class="fa-regular fa-user"></i>

                    <span>Đăng nhập</span>

                </a>

                <a href="<?= e(url('frontend/dang_nhap/register.php')) ?>">

                    <i class="fa-solid fa-user-plus"></i>

                    <span>Đăng ký</span>

                </a>

            <?php endif; ?>

        </div>

    </div>

    <!-- ========================================
         8. MENU DIEU HUONG THEO VAI TRO
    ======================================== -->

    <nav class="navigation role-navigation"

         aria-label="Menu chính">

        <div class="container nav-inner">

            <!-- TEN MENU CHINH -->

            <a href="<?= e(url($menuHome)) ?>"

               class="category-menu">

                <i class="fa-solid <?= e($menuIcon) ?>"></i>

                <?= e($menuTitle) ?>

            </a>

            <!-- HIEN THI CAC MUC MENU -->

            <?php foreach (
                $menuItems as [$path, $label, $icon]
            ): ?>

                <a href="<?= e(url($path)) ?>"
                   class="<?= activeClass($path) ?>">

                    <?php if ($icon !== ''): ?>

                        <i class="fa-solid <?= e($icon) ?>"></i>

                    <?php endif; ?>

                    <?= e($label) ?>

                </a>

            <?php endforeach; ?>

        </div>

    </nav>

</header>
