<?php

require_once __DIR__ . '/functions.php';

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

    $menuHome = 'seller/index.php';

    $menuItems = [

        [
            'seller/index.php',
            'Tổng quan',
            'fa-gauge-high'
        ],

        [
            'quanlysanpham.php',
            'Quản lý sản phẩm',
            'fa-box'
        ],

        [
            'seller/donhang.php',
            'Quản lý đơn hàng',
            'fa-receipt'
        ],

        [
            'taikhoan.php',
            'Tài khoản',
            'fa-user'
        ],

        [
            'index.php',
            'Về cửa hàng',
            'fa-house'
        ]

    ];

// ========================================
// 2. MENU QUAN TRI VIEN
// ========================================

} elseif ($isAdmin) {

    $menuTitle = 'Quản trị hệ thống';

    $menuIcon = 'fa-shield-halved';

    $menuHome = 'admin/index.php';

    $menuItems = [

        [
            'admin/index.php',
            'Tổng quan',
            'fa-gauge-high'
        ],

        [
            'quanlysanpham.php',
            'Sản phẩm',
            'fa-box'
        ],

        [
            'admin/danhmuc.php',
            'Danh mục',
            'fa-layer-group'
        ],

        [
            'donhang.php',
            'Đơn hàng',
            'fa-receipt'
        ],

        [
            'admin/taikhoan.php',
            'Tài khoản',
            'fa-users'
        ],

        [
            'admin/voucher.php',
            'Voucher',
            'fa-ticket'
        ],

        [
            'admin/thanhtoan.php',
            'Thanh toán',
            'fa-wallet'
        ],

        [
            'admin/thongke.php',
            'Thống kê',
            'fa-chart-line'
        ],

        [
            'index.php',
            'Về cửa hàng',
            'fa-house'
        ]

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

?>

<!DOCTYPE html>

<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($pageTitle) ?> | qlbanhang
    </title>

    <!-- FONT CHU -->

    <link rel="preconnect"
          href="https://fonts.googleapis.com">

    <link rel="preconnect"
          href="https://fonts.gstatic.com"
          crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    <!-- FONT AWESOME -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <!-- CSS CHINH -->

    <link rel="stylesheet"
          href="<?= e(url('css/style.css')) ?>">

    <!-- CSS QUAN TRI -->

    <link rel="stylesheet"
          href="<?= e(url('css/admin.css')) ?>">

    <!-- CSS BO SUNG CHO MENU PHAN QUYEN -->

    <style>

        .header .role-navigation .nav-inner {

            gap: 24px;

            overflow-x: auto;

            scrollbar-width: thin;

            padding: 6px 0;
        }

        .header .role-navigation .nav-inner a {

            display: inline-flex;

            align-items: center;

            gap: 7px;

            flex-shrink: 0;

            white-space: nowrap;
        }

        .header .role-navigation .category-menu i {

            margin-right: 0;
        }

        .header .role-heading {

            flex: 1;

            min-width: 0;

            display: flex;

            align-items: center;

            gap: 12px;

            padding: 14px 18px;

            border-radius: 12px;

            border: 1px solid #d5ebe3;

            background: #f0faf6;

            color: #087f75;

            font-size: 13px;

            font-weight: 700;
        }

        @media (max-width: 850px) {

            .header .role-heading {

                order: 3;

                flex: 0 0 100%;

                margin-bottom: 15px;
            }
        }

    </style>

</head>

<body>

<!-- ========================================
     5. HEADER CHINH
======================================== -->

<header class="header">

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
                        ? 'TRUNG TÂM QUẢN LÝ NGƯỜI BÁN'
                        : 'TRUNG TÂM QUẢN TRỊ HỆ THỐNG' ?>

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

                    <a href="<?= e(url('yeuthich.php')) ?>">

                        <i class="fa-regular fa-heart"></i>

                        <span>Yêu thích</span>

                    </a>

                    <!-- GIO HANG -->

                    <a href="<?= e(url('giohang.php')) ?>"

                       class="header-cart">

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

                    <a href="<?= e(url('donhang.php')) ?>">

                        <i class="fa-solid fa-box-open"></i>

                        <span>Đơn hàng</span>

                    </a>

                <!-- =================================
                     NGUOI BAN
                ================================== -->

                <?php elseif ($isSeller): ?>

                    <a href="<?= e(
                        url('seller/index.php')
                    ) ?>">

                        <i class="fa-solid fa-store"></i>

                        <span>Người bán</span>

                    </a>

                <!-- =================================
                     QUAN TRI VIEN
                ================================== -->

                <?php elseif ($isAdmin): ?>

                    <a href="<?= e(
                        url('admin/index.php')
                    ) ?>">

                        <i class="fa-solid fa-gauge-high"></i>

                        <span>Quản trị</span>

                    </a>

                <?php endif; ?>

                <!-- TAI KHOAN CA NHAN -->

                <a href="<?= e(url('taikhoan.php')) ?>">

                    <i class="fa-regular fa-circle-user"></i>

                    <span>Tài khoản</span>

                </a>

                <!-- DANG XUAT -->

                <form method="POST"

                      action="<?= e(url('logout.php')) ?>"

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

                <a href="<?= e(url('login.php')) ?>">

                    <i class="fa-regular fa-user"></i>

                    <span>Đăng nhập</span>

                </a>

                <a href="<?= e(url('register.php')) ?>">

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

                <a href="<?= e(url($path)) ?>">

                    <?php if ($icon !== ''): ?>

                        <i class="fa-solid <?= e($icon) ?>"></i>

                    <?php endif; ?>

                    <?= e($label) ?>

                </a>

            <?php endforeach; ?>

        </div>

    </nav>

</header>