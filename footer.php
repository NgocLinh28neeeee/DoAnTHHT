<?php if (!isManagePage()): ?>

<footer class="footer">

    <div class="container footer-grid">

        <div class="footer-about">

            <a class="logo" href="<?= url() ?>">

                <span class="logo-icon">
                    <i class="fa-solid fa-bag-shopping"></i>
                </span>

                <span class="logo-name"><?= e(setting('site_name', 'qlbanhang')) ?>.</span>

            </a>

            <p>
                Không gian mua sắm trực tuyến hiện đại,
                mang đến những lựa chọn đa dạng
                dành cho cuộc sống của bạn.
            </p>

        </div>

        <div>

            <h3>Khám phá</h3>

            <a href="<?= url() ?>">Trang chủ</a>

            <a href="<?= url('index.php?all=1') ?>">
                Tất cả sản phẩm
            </a>

            <a href="<?= url('index.php#categories') ?>">
                Danh mục sản phẩm
            </a>

        </div>

        <div>

            <h3>Mua sắm</h3>

            <a href="<?= url('index.php?sale=1') ?>">
                Ưu đãi hôm nay
            </a>

            <a href="<?= url('index.php?featured=1') ?>">
                Sản phẩm nổi bật
            </a>

        </div>

        <div>

            <h3>Về chúng tôi</h3>

            <p>
                Website bán hàng trực tuyến
                tích hợp thanh toán tự động.
            </p>

            <p>
                Đồ án tích hợp hệ thống
            </p>

            <?php foreach (['site_address', 'site_phone', 'site_email'] as $key): ?>
                <?php if (setting($key) !== ''): ?>
                    <p><?= e(setting($key)) ?></p>
                <?php endif; ?>
            <?php endforeach; ?>

            <a href="<?= url('frontend/shopping/chinhsach.php') ?>">
                Chính sách bán hàng
            </a>

        </div>

    </div>

    <div class="container footer-bottom">

        <span>
            © <?= date('Y') ?> <?= e(setting('site_name', 'qlbanhang')) ?>.
        </span>

        <span>
            Designed for modern shopping.
        </span>

    </div>

</footer>

<?php endif; ?>

<!-- Nút quay lại đầu trang -->
<button id="backTop"
        class="back-top"
        aria-label="Quay lại đầu trang"
        hidden>

    <i class="fa-solid fa-arrow-up"></i>

</button>

<script src="<?= e(assetUrl('frontend/js/main.js')) ?>" defer></script>

</body>
</html>