
<?php

require_once __DIR__ . '/functions.php';

$user = requireRole('customer');

$userId = (int) $user['id'];

$pageTitle = 'Sản phẩm yêu thích';

// =================================
// 1. THEM HOAC BO YEU THICH
// =================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $action = postText('action');

    $productId = filter_var(
        postText('product_id'),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$productId ||
        !in_array($action, ['add', 'remove'], true)) {

        http_response_code(400);

        exit('Yêu cầu không hợp lệ.');
    }

    $returnPage = postText('return') === 'detail'
        ? 'chitiet.php?id=' . $productId
        : 'yeuthich.php';

    try {

        if ($action === 'add') {

            // Kiem tra san pham dang duoc kinh doanh
            $stmt = $conn->prepare(
                "SELECT p.id FROM products p
                 JOIN categories c
                    ON c.id = p.category_id
                 WHERE p.id = ?
                 AND p.status = 1
                 AND c.status = 1"
            );

            $stmt->bind_param('i', $productId);

            $stmt->execute();

            $exists =
                $stmt->get_result()->num_rows > 0;

            $stmt->close();

            if (!$exists) {

                shopMessage(
                    'Sản phẩm không còn khả dụng.',
                    true
                );

                redirect('yeuthich.php');
            }

            // Them san pham, khong tao ban ghi trung
            $stmt = $conn->prepare(
                "INSERT INTO favorites
                (user_id, product_id)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE
                product_id = VALUES(product_id)"
            );

            $stmt->bind_param(
                'ii', $userId, $productId
            );

            $stmt->execute();
            $stmt->close();

            shopMessage(
                'Đã lưu sản phẩm vào danh sách yêu thích.'
            );

        } else {

            // Bo yeu thich
            $stmt = $conn->prepare(
                "DELETE FROM favorites
                 WHERE user_id = ?
                 AND product_id = ?"
            );

            $stmt->bind_param(
                'ii', $userId, $productId
            );

            $stmt->execute();
            $stmt->close();

            shopMessage('Đã bỏ yêu thích sản phẩm.');
        }

    } catch (mysqli_sql_exception $ex) {

        error_log($ex->getMessage());

        shopMessage(
            'Không thể cập nhật danh sách yêu thích.',
            true
        );
    }

    redirect($returnPage);
}

// =================================
// 2. LAY DANH SACH YEU THICH
// =================================

$stmt = $conn->prepare(
    "SELECT p.*,
            c.name AS category_name,
            c.status AS category_status
     FROM favorites f
     JOIN products p ON p.id = f.product_id
     JOIN categories c ON c.id = p.category_id
     WHERE f.user_id = ?
     ORDER BY f.id DESC"
);

$stmt->bind_param('i', $userId);

$stmt->execute();

$products = $stmt->get_result()
                 ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

$message = takeShopMessage();

require 'header.php';

?>

<main class="container shopping-page">

    <div class="breadcrumb">

        <a href="<?= url() ?>">Trang chủ</a>
        / Sản phẩm yêu thích

    </div>

    <div class="section-heading">

        <div>

            <span class="eyebrow">
                YOUR WISHLIST
            </span>

            <h2>Sản phẩm yêu thích</h2>

            <p>
                <?= count($products) ?> sản phẩm đã lưu
            </p>

        </div>

        <a href="<?= url('index.php#products') ?>">
            Khám phá thêm →
        </a>

    </div>

    <?php if ($message): ?>

        <div class="alert
            <?= $message['error']
                ? 'alert-error'
                : 'alert-success' ?>">

            <?= e($message['text']) ?>

        </div>

    <?php endif; ?>

    <?php if (!$products): ?>

        <div class="shopping-empty">

            <div class="empty-icon">
                <i class="fa-regular fa-heart"></i>
            </div>

            <h2>Chưa có sản phẩm yêu thích</h2>

            <p>
                Lưu lại những sản phẩm bạn quan tâm
                để dễ dàng tìm kiếm sau này.
            </p>

            <a class="btn btn-primary"
               href="<?= url('index.php#products') ?>">

                Khám phá ngay

            </a>

        </div>

    <?php else: ?>

        <div class="product-grid">

            <?php foreach ($products as $p): ?>

                <?php

                $image = productImage($p['image']);

                $available =
                    $p['status'] == 1 &&
                    $p['category_status'] == 1;

                $percent = discount(
                    $p['price'],
                    $p['old_price']
                );

                ?>

                <article class="product-card favorite-card">

                    <div class="product-image">

                        <?php if ($image): ?>

                            <img src="<?= e($image) ?>"
                                 alt="<?= e($p['name']) ?>">

                        <?php else: ?>

                            <span class="placeholder">
                                Đang cập nhật ảnh
                            </span>

                        <?php endif; ?>

                        <?php if ($percent > 0): ?>

                            <span class="discount">
                                -<?= $percent ?>%
                            </span>

                        <?php endif; ?>

                        <!-- Nut bo yeu thich -->
                        <form method="POST"
                              class="favorite-remove">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= e(csrfToken()) ?>">

                            <input type="hidden"
                                   name="action"
                                   value="remove">

                            <input type="hidden"
                                   name="product_id"
                                   value="<?= (int) $p['id'] ?>">

                            <button type="submit"
                                    title="Bỏ yêu thích"
                                    aria-label="Bỏ yêu thích">

                                <i class="fa-solid fa-heart"></i>

                            </button>

                        </form>

                    </div>

                    <div class="product-info">

                        <span class="product-category">

                            <?= e($p['category_name']) ?>

                        </span>

                        <h3><?= e($p['name']) ?></h3>

                        <div class="price-row">

                            <strong>

                                <?= money($p['price']) ?>

                            </strong>

                            <?php if ($percent > 0): ?>

                                <del>

                                    <?= money($p['old_price']) ?>

                                </del>

                            <?php endif; ?>

                        </div>

                        <div class="stock">

                            <?php if (!$available): ?>

                                Ngừng kinh doanh

                            <?php elseif ($p['stock'] == 0): ?>

                                Hết hàng

                            <?php else: ?>

                                Còn hàng

                            <?php endif; ?>

                        </div>

                        <?php if ($available && $p['stock'] > 0): ?>

                            <form method="POST"
                                  action="<?= url('giohang.php') ?>">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= e(csrfToken()) ?>">

                                <input type="hidden"
                                       name="action"
                                       value="add">

                                <input type="hidden"
                                       name="product_id"
                                       value="<?= (int) $p['id'] ?>">

                                <input type="hidden"
                                       name="quantity"
                                       value="1">

                                <button class="btn btn-primary favorite-add"
                                        type="submit">

                                    <i class="fa-solid fa-cart-plus"></i>

                                    Thêm vào giỏ

                                </button>

                            </form>

                        <?php endif; ?>

                        <?php if ($available): ?>

                            <a class="favorite-detail"
                               href="<?= url(
                                   'chitiet.php?id=' . $p['id']
                               ) ?>">

                                Xem chi tiết →

                            </a>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</main>

<?php require 'footer.php'; ?>
