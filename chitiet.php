
<?php

require_once __DIR__ . '/functions.php';

// Lấy ID sản phẩm từ URL
$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(404);
    exit('Sản phẩm không tồn tại.');
}

// Truy vấn sản phẩm theo ID
$stmt = $conn->prepare(
    "SELECT p.*, c.name AS category_name
     FROM products p
     JOIN categories c ON p.category_id = c.id
     WHERE p.id = ?
     AND p.status = 1
     AND c.status = 1"
);

$stmt->bind_param('i', $id);

$stmt->execute();

$product = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$product) {
    http_response_code(404);
    exit('Không tìm thấy sản phẩm.');
}

$pageTitle = $product['name'];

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

require 'header.php';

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
                  action="<?= url('giohang.php') ?>"
                  class="purchase-form">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrfToken()) ?>">

                <input type="hidden"
                       name="product_id"
                       value="<?= (int) $product['id'] ?>">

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
                            value="buy"
                            class="btn btn-cart">

                        <i class="fa-solid fa-cart-plus"></i>

                        Thêm vào giỏ hàng

                    </button>

                    <button type="submit"
                            name="action"
                            value="add"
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
              action="<?= url('yeuthich.php') ?>">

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
           href="<?= url('login.php') ?>">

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

</main>

<?php require 'footer.php'; ?>
