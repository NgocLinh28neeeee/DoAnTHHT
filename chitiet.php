<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// Lấy ID sản phẩm từ URL
$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    abortPage(404, 'Sản phẩm không tồn tại.');
}

// Truy vấn sản phẩm theo ID
$stmt = $conn->prepare(
    "SELECT p.*, c.name AS category_name
     FROM products p
     JOIN categories c ON p.category_id = c.id
     WHERE p.id = ?
     AND " . visibleSql()
);

$stmt->bind_param('i', $id);

$stmt->execute();

$product = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$product) {
    abortPage(404, 'Không tìm thấy sản phẩm.');
}

$pageTitle = $product['name'];

$variants = variantsOf($product['id']);

$shop = $product['seller_id'] !== null
    ? shopOf($product['seller_id'])
    : null;

$rating = dbRow(
    "SELECT COUNT(*) AS total, AVG(rating) AS average
     FROM reviews WHERE product_id = ? AND status = 'visible'",
    [(int) $product['id']]
);

$reviews = dbAll(
    "SELECT r.*, u.fullname FROM reviews r
     JOIN users u ON u.id = r.user_id
     WHERE r.product_id = ? AND r.status = 'visible'
     ORDER BY r.id DESC LIMIT 50",
    [(int) $product['id']]
);

$image = productImage($product['image']);

$percent = discount(
    $product['price'],
    $product['old_price']
);


$buyer = currentUser();

$customer = $buyer &&
    $buyer['role'] === 'customer';

$favorite = false;

if ($customer) {

    $favorite = isFavorite(
        (int) $buyer['id'],
        (int) $product['id']
    );
}

$message = takeShopMessage();

require __DIR__ . '/../giao_dien_chung/header.php';

?>

<main class="container">

    <!-- Duong dan dieu huong -->
    <div class="breadcrumb">

        <a href="<?= url() ?>">
            Trang chủ
        </a>

        &nbsp; / &nbsp;

        <a href="<?= url(
            'index.php?category='
            . $product['category_id']
            . '#products'
        ) ?>">

            <?= e($product['category_name']) ?>

        </a>

        &nbsp; / &nbsp;

        <?= e($product['name']) ?>

    </div>

    <!-- Thong tin san pham -->
    <section class="detail-card">

        <div class="detail-image">

            <?php if ($image): ?>

                <img src="<?= e($image) ?>"
                     alt="<?= e($product['name']) ?>">

            <?php else: ?>

                <span class="placeholder">
                    Đang cập nhật ảnh
                </span>

            <?php endif; ?>

        </div>

        <div class="detail-info">

        <?php if ($message): ?>

    <div class="alert
        <?= $message['error']
            ? 'alert-error'
            : 'alert-success' ?>">

        <?= e($message['text']) ?>

    </div>

<?php endif; ?>

            <span class="eyebrow">
                <?= e($product['category_name']) ?>
            </span>

            <h1><?= e($product['name']) ?></h1>

            <div class="detail-sku">

                Mã sản phẩm:
                <?= e($product['sku']) ?>

            </div>

            <div class="detail-meta">

                <?php if ((int) $rating['total'] > 0): ?>

                    <a href="#reviews">
                        <?= stars($rating['average']) ?>
                        <?= number_format((float) $rating['average'], 1, ',', '.') ?>
                        (<?= (int) $rating['total'] ?> đánh giá)
                    </a>

                <?php else: ?>

                    <span>Chưa có đánh giá</span>

                <?php endif; ?>

                <?php if ($shop): ?>

                    <a href="<?= url('frontend/products/cuahang.php?id=' . $shop['seller_id']) ?>">
                        <i class="fa-solid fa-store"></i>
                        <?= e($shop['name']) ?>
                    </a>

                <?php endif; ?>

            </div>

            <div class="detail-price">

                <div class="price-row">

                    <strong>
                        <?= money($product['price']) ?>
                    </strong>

                    <?php if ($percent > 0): ?>

                        <del>
                            <?= money(
                                $product['old_price']
                            ) ?>
                        </del>

                    <?php endif; ?>

                </div>

                <?php if ($percent > 0): ?>

                    <p>
                        Tiết kiệm <?= $percent ?>%
                    </p>

                <?php endif; ?>

            </div>

            <div class="stock
                <?= $product['stock'] > 0
                    ? '' : 'out-stock' ?>">

                <i class="fa-solid fa-circle"></i>

                <?= $product['stock'] > 0
                    ? 'Còn hàng'
                    : 'Hết hàng' ?>

            </div>

            <p>
                Số lượng trong kho:
                <?= (int) $product['stock'] ?>
            </p>

            <div class="detail-description">

                <h3>Mô tả sản phẩm</h3>

                <p>
                    <?= nl2br(
                        e($product['description'])
                    ) ?>
                </p>

            </div>

            <div class="detail-note">

                <i class="fa-solid fa-circle-info"></i>

                Giá và tình trạng sản phẩm
                được cập nhật từ hệ thống.

            </div>

            
<div class="purchase-area">

    <?php if ($customer): ?>

        <?php if ($product['stock'] > 0): ?>

            <form method="POST"
                  action="<?= url('frontend/shopping/giohang.php') ?>"
                  class="purchase-form">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrfToken()) ?>">

                <input type="hidden"
                       name="product_id"
                       value="<?= (int) $product['id'] ?>">

                <?php if ($variants): ?>

                    <fieldset class="variant-list">

                        <legend>Phân loại</legend>

                        <?php foreach ($variants as $v): ?>

                            <label>
                                <input type="radio"
                                       name="variant_id"
                                       value="<?= (int) $v['id'] ?>"
                                       required
                                       <?= $v['stock'] > 0 ? '' : 'disabled' ?>>
                                <span>
                                    <?= e($v['name']) ?>
                                    <small><?= $v['stock'] > 0
                                        ? 'còn ' . (int) $v['stock']
                                        : 'hết hàng' ?></small>
                                </span>
                            </label>

                        <?php endforeach; ?>

                    </fieldset>

                <?php endif; ?>

                <div class="purchase-quantity">

                    <label for="buyQuantity">

                        Số lượng

                    </label>

                    <div class="quantity-control">

                        <button type="button"
                                data-step="-1"
                                aria-label="Giảm số lượng">

                            −

                        </button>

                        <input type="number"
                               name="quantity"
                               id="buyQuantity"
                               min="1"
                               max="<?= min(
                                   999,
                                   (int) $product['stock']
                               ) ?>"
                               value="1"
                               required>

                        <button type="button"
                                data-step="1"
                                aria-label="Tăng số lượng">

                            +

                        </button>

                    </div>

                </div>

                <div class="purchase-total">

                    <span>Tạm tính:</span>

                    <strong id="purchaseTotal"
                            data-price="<?= e($product['price']) ?>">

                        <?= money($product['price']) ?>

                    </strong>

                </div>

                <div class="purchase-buttons">

                    <button type="submit"
                            name="action"
                            value="add"
                            class="btn btn-cart">

                        <i class="fa-solid fa-cart-plus"></i>

                        Thêm vào giỏ hàng

                    </button>

                    <button type="submit"
                            name="action"
                            value="buy"
                            class="btn btn-primary">

                        Mua ngay

                        <i class="fa-solid fa-arrow-right"></i>

                    </button>

                </div>

            </form>

        <?php else: ?>

            <div class="alert alert-error">

                Sản phẩm hiện đã hết hàng.

            </div>

        <?php endif; ?>

        <!-- Nut yeu thich -->
        <form method="POST"
              action="<?= url('frontend/products/yeuthich.php') ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrfToken()) ?>">

            <input type="hidden"
                   name="product_id"
                   value="<?= (int) $product['id'] ?>">

            <input type="hidden"
                   name="return"
                   value="detail">

            <button type="submit"
                    name="action"
                    value="<?= $favorite
                        ? 'remove'
                        : 'add' ?>"
                    class="favorite-button
                        <?= $favorite ? 'is-favorite' : '' ?>">

                <i class="<?= $favorite
                    ? 'fa-solid'
                    : 'fa-regular' ?> fa-heart"></i>

                <?= $favorite
                    ? 'Đã yêu thích'
                    : 'Thêm vào yêu thích' ?>

            </button>

        </form>

    <?php elseif (!$buyer): ?>

        <div class="detail-note">

            Vui lòng đăng nhập tài khoản khách hàng
            để mua sản phẩm và lưu vào yêu thích.

        </div>

        <a class="btn btn-primary"
           href="<?= url('frontend/dang_nhap/login.php') ?>">

            <i class="fa-regular fa-user"></i>

            Đăng nhập để mua hàng

        </a>

    <?php else: ?>

        <div class="detail-note">

            Chức năng mua hàng dành cho
            tài khoản Customer.

        </div>

    <?php endif; ?>

    <a class="continue-shopping"
       href="<?= url('index.php#products') ?>">

        <i class="fa-solid fa-arrow-left"></i>

        Tiếp tục mua sắm

    </a>

</div>


        </div>

    </section>

    <!-- DANH GIA SAN PHAM -->
    <section class="section" id="reviews">

        <div class="section-heading">

            <h2>Đánh giá từ khách hàng</h2>

            <?php if ($customer): ?>
                <a href="<?= url('frontend/products/danhgia.php') ?>">Viết đánh giá</a>
            <?php endif; ?>

        </div>

        <?php if (!$reviews): ?>
            <p>Sản phẩm chưa có đánh giá nào.</p>
        <?php endif; ?>

        <?php foreach ($reviews as $r): ?>

            <article class="review">

                <strong><?= e($r['fullname']) ?></strong>
                <?= stars($r['rating']) ?>
                <small><?= e(substr($r['created_at'], 0, 10)) ?></small>

                <p><?= nl2br(e($r['comment'])) ?></p>

                <?php if ($r['reply']): ?>
                    <blockquote>
                        <strong>Phản hồi của người bán</strong>
                        <?= nl2br(e($r['reply'])) ?>
                    </blockquote>
                <?php endif; ?>

                <?php if ($buyer && (int) $r['user_id'] !== (int) $buyer['id']
                    && $customer): ?>

                    <details>
                        <summary>Báo cáo đánh giá này</summary>

                        <form method="POST" action="<?= url('frontend/products/danhgia.php') ?>">
                            <?= csrfField() ?>
                            <input type="hidden" name="review_id"
                                   value="<?= (int) $r['id'] ?>">
                            <input name="reason" maxlength="500" required
                                   placeholder="Lý do báo cáo">
                            <button class="btn btn-outline"
                                    name="action" value="report">Gửi báo cáo</button>
                        </form>
                    </details>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

    </section>

</main>

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>
