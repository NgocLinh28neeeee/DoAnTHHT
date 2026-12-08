
<?php

require_once __DIR__ . '/functions.php';

$pageTitle = 'Mua sắm trực tuyến';

// Nhận từ khóa tìm kiếm
$q = isset($_GET['q']) && is_string($_GET['q'])
    ? trim($_GET['q']) : '';

// Nhận danh mục được chọn
$category = max(0, (int) ($_GET['category'] ?? 0));

// Lọc sản phẩm
$sale = ($_GET['sale'] ?? '') === '1';
$featured = ($_GET['featured'] ?? '') === '1';

// Loc san pham theo khoang gia

$minPrice = filter_input(
    INPUT_GET,
    'min_price',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0]]
) ?: 0;

$maxPrice = filter_input(
    INPUT_GET,
    'max_price',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0]]
) ?: 0;

// Sap xep san pham

$sort = $_GET['sort'] ?? 'default';

$sortOptions = [
    'default' => 'p.featured DESC, p.id ASC',
    'price_asc' => 'p.price ASC, p.id ASC',
    'price_desc' => 'p.price DESC, p.id ASC',
    'newest' => 'p.id DESC',
    'name_asc' => 'p.name ASC, p.id ASC'
];

if (!is_string($sort) ||
    !isset($sortOptions[$sort])) {

    $sort = 'default';
}

// Lấy danh sách danh mục
$categories = $conn->query(
    "SELECT * FROM categories
     WHERE status = 1
     ORDER BY id"
)->fetch_all(MYSQLI_ASSOC);

// Lấy danh sách sản phẩm
$sql = "SELECT p.*, c.name AS category_name
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE p.status = 1
        AND c.status = 1
        AND (? = 0 OR p.category_id = ?)
        AND p.name LIKE ?";

if ($sale) {
    $sql .= " AND p.old_price > p.price";
}

if ($featured) {
    $sql .= " AND p.featured = 1";
}

// Dieu kien loc gia

$sql .= " AND p.price >= ?";

$sql .= " AND (? = 0 OR p.price <= ?)";

// Sap xep theo lua chon

$sql .= " ORDER BY " . $sortOptions[$sort];

$keyword = '%' . $q . '%';

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    'iisiii',
    $category,
    $category,
    $keyword,
    $minPrice,
    $maxPrice,
    $maxPrice
);

$stmt->execute();

$products = $stmt->get_result()
                 ->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Biểu tượng danh mục
$icons = [
    'cong-nghe' => 'fa-headphones',
    'thoi-trang' => 'fa-shirt',
    'my-pham' => 'fa-spa',
    'phu-kien' => 'fa-bag-shopping',
    'gia-dung' => 'fa-mug-hot',
    'van-phong-pham' => 'fa-book',
    'sach' => 'fa-book',
    'the-thao' => 'fa-basketball',
    'doi-song' => 'fa-leaf'
];

require 'header.php';

?>

<main class="container">

    <!-- ======================
         BANNER QUANG CAO
    ======================= -->

    <section class="hero-grid">

        <div class="hero-main">

            <div class="hero-content">

                <span class="eyebrow">
                    THE LIFESTYLE COLLECTION
                </span>

                <h1>
                    Mua sắm thông minh.
                    <span>Sống theo cách bạn.</span>
                </h1>

                <p>
                    Khám phá những sản phẩm được lựa chọn
                    dành cho cuộc sống hiện đại.
                </p>

                <a href="#products"
                   class="btn btn-primary">

                    Khám phá ngay

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>

            <div class="hero-art">

                <span class="hero-circle"></span>

                <img src="<?= url('images/bag.jpg') ?>"
                     alt="Túi xách Mint Classic">

                <div class="hero-label">
                    THE MINT EDIT
                </div>

            </div>

        </div>

        <div class="hero-side">

            <div class="small-banner banner-dark">

                <div>
                    <span>DAILY DEALS</span>
                    <h2>Ưu đãi<br>mỗi ngày.</h2>

                    <a href="<?= url('index.php?sale=1#products') ?>">
                        Mua ngay →
                    </a>
                </div>

                <img src="<?= url('images/headphone.jpg') ?>"
                     alt="Tai nghe">

            </div>

            <div class="small-banner banner-cream">

                <div>
                    <span>STYLE EDIT</span>
                    <h2>Phong cách<br>của riêng bạn.</h2>

                    <a href="<?= url('index.php?featured=1#products') ?>">
                        Khám phá →
                    </a>
                </div>

                <img src="<?= url('images/shoulder-bag.jpg') ?>"
                     alt="Túi đeo vai">

            </div>

        </div>

    </section>

    <!-- ======================
         THANH TIEN ICH
    ======================= -->

    <section class="benefits">

        <div class="benefit">

            <i class="fa-solid fa-box-open"></i>

            <div>
                <strong>Đa dạng sản phẩm</strong>
                <small>Nhiều lựa chọn mua sắm</small>
            </div>

        </div>

        <div class="benefit">

            <i class="fa-solid fa-tags"></i>

            <div>
                <strong>Giá cả minh bạch</strong>
                <small>Thông tin rõ ràng</small>
            </div>

        </div>

        <div class="benefit">

            <i class="fa-solid fa-store"></i>

            <div>
                <strong>Mua sắm tiện lợi</strong>
                <small>Khám phá mọi lúc</small>
            </div>

        </div>

        <div class="benefit">

            <i class="fa-solid fa-gift"></i>

            <div>
                <strong>Ưu đãi hấp dẫn</strong>
                <small>Nhiều sản phẩm giảm giá</small>
            </div>

        </div>

    </section>

    <!-- ======================
         DANH MUC SAN PHAM
    ======================= -->

    <section class="section" id="categories">

        <div class="section-heading">

            <div>

                <span class="eyebrow">
                    EXPLORE OUR COLLECTION
                </span>

                <h2>Danh mục mua sắm</h2>

            </div>

            <a href="<?= url('index.php#products') ?>">
                Xem tất cả →
            </a>

        </div>

        <div class="category-grid">

            <?php foreach ($categories as $c): ?>

                <a class="category-card
                    <?= $category === (int)$c['id']
                        ? 'selected' : '' ?>"

                   href="<?= url(
                       'index.php?category='
                       . $c['id'] . '#products'
                   ) ?>">

                    <div class="category-icon">

                        <i class="fa-solid
                            <?= e(
                                $icons[$c['slug']]
                                ?? 'fa-box'
                            ) ?>">
                        </i>

                    </div>

                    <strong><?= e($c['name']) ?></strong>

                </a>

            <?php endforeach; ?>

        </div>

    </section>

    <!-- ======================
         KHU VUC KHUYEN MAI
    ======================= -->

    <section class="deal-strip">

        <div class="deal-title">

            <div class="deal-icon">
                <i class="fa-solid fa-bolt"></i>
            </div>

            <div>
                <span>SHOPPING FESTIVAL</span>

                <h2>Ưu đãi dành riêng cho bạn</h2>

                <p>Khám phá những sản phẩm đang giảm giá.</p>
            </div>

        </div>

        <a class="btn btn-white"
           href="<?= url('index.php?sale=1#products') ?>">

            Xem ưu đãi

            <i class="fa-solid fa-arrow-right"></i>

        </a>

    </section>

    <!-- ======================
         DANH SACH SAN PHAM
    ======================= -->

    <section class="section" id="products">

        <div class="section-heading">

            <div>

                <span class="eyebrow">
                    SELECTED FOR YOU
                </span>

                <h2>

                    <?php if ($q !== ''): ?>

                        Kết quả tìm kiếm: <?= e($q) ?>

                    <?php elseif ($sale): ?>

                        Sản phẩm ưu đãi

                    <?php elseif ($featured): ?>

                        Sản phẩm nổi bật

                    <?php else: ?>

                        Gợi ý dành cho bạn

                    <?php endif; ?>

                </h2>

                <p>
                    Hiển thị <?= count($products) ?> sản phẩm
                </p>

            </div>

            <a href="<?= url('index.php#products') ?>">
                Xem tất cả →
            </a>

        </div>

        <form method="GET"
      action="<?= url('index.php#products') ?>"
      class="advanced-filters">

    <input type="hidden"
           name="q"
           value="<?= e($q) ?>">

    <input type="hidden"
           name="category"
           value="<?= (int) $category ?>">

    <?php if ($sale): ?>

        <input type="hidden"
               name="sale"
               value="1">

    <?php endif; ?>

    <?php if ($featured): ?>

        <input type="hidden"
               name="featured"
               value="1">

    <?php endif; ?>

    <div class="filter-field">

        <label>Giá từ</label>

        <input type="number"
               name="min_price"
               min="0"
               placeholder="0 đ"
               value="<?= $minPrice ?: '' ?>">

    </div>

    <div class="filter-field">

        <label>Giá đến</label>

        <input type="number"
               name="max_price"
               min="0"
               placeholder="Không giới hạn"
               value="<?= $maxPrice ?: '' ?>">

    </div>

    <div class="filter-field">

        <label>Sắp xếp</label>

        <select name="sort">

            <?php

            $labels = [
                'default' => 'Mặc định',
                'price_asc' => 'Giá thấp đến cao',
                'price_desc' => 'Giá cao đến thấp',
                'newest' => 'Mới nhất',
                'name_asc' => 'Tên A - Z'
            ];

            foreach ($labels as $value => $label):

            ?>

                <option value="<?= e($value) ?>"

                    <?= $sort === $value
                        ? 'selected' : '' ?>>

                    <?= e($label) ?>

                </option>

            <?php endforeach; ?>

        </select>

    </div>

    <button type="submit"
            class="btn btn-primary">

        <i class="fa-solid fa-filter"></i>

        Áp dụng

    </button>

    <a class="btn btn-outline"
       href="<?= url('index.php#products') ?>">

        Đặt lại

    </a>

</form>
        
        <!-- Bộ lọc nhanh -->
        <div class="product-filters">

            <a href="<?= url('index.php#products') ?>"
               class="<?= !$category && !$sale &&
                   !$featured && $q === ''
                   ? 'active' : '' ?>">

                Tất cả

            </a>

            <a href="<?= url('index.php?featured=1#products') ?>"
               class="<?= $featured ? 'active' : '' ?>">

                Nổi bật

            </a>

            <a href="<?= url('index.php?sale=1#products') ?>"
               class="<?= $sale ? 'active' : '' ?>">

                Đang giảm giá

            </a>

        </div>

        <?php if (!$products): ?>

            <div class="empty-state">

                <i class="fa-solid fa-magnifying-glass"></i>

                <h3>Không tìm thấy sản phẩm</h3>

                <p>Vui lòng thử từ khóa khác.</p>

            </div>

        <?php endif; ?>

        <div class="product-grid">

            <?php foreach ($products as $p): ?>

                <?php

                $image = productImage($p['image']);

                $percent = discount(
                    $p['price'],
                    $p['old_price']
                );

                $detailUrl = url(
                    'chitiet.php?id=' . $p['id']
                );

                ?>

                <article class="product-card">

                    <a class="product-image"
                       href="<?= e($detailUrl) ?>">

                        <?php if ($image): ?>

                            <img src="<?= e($image) ?>"
                                 alt="<?= e($p['name']) ?>"
                                 loading="lazy">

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

                    </a>

                    <div class="product-info">

                        <span class="product-category">
                            <?= e($p['category_name']) ?>
                        </span>

                        <h3>

                            <a href="<?= e($detailUrl) ?>">
                                <?= e($p['name']) ?>
                            </a>

                        </h3>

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

                        <div class="stock
                            <?= $p['stock'] > 0
                                ? '' : 'out-stock' ?>">

                            <i class="fa-solid fa-circle"></i>

                            <?= $p['stock'] > 0
                                ? 'Còn hàng'
                                : 'Hết hàng' ?>

                        </div>

                        <a href="<?= e($detailUrl) ?>"
                           class="product-button">

                            Xem sản phẩm

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    </section>

</main>

<?php require 'footer.php'; ?>
