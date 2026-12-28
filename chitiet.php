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

$gallery = productGallery($product, $variants);

// Gia tung phan loai. Phan loai khong co gia rieng thi theo gia chung
foreach ($variants as &$v) {
    $v['price'] = (int) ($v['price'] ?? $product['price']);
}

unset($v);

$prices = array_column($variants, 'price') ?: [(int) $product['price']];
$manyPrices = min($prices) !== max($prices);

$percent = discount(
    $product['price'],
    $product['old_price']
);

$sold = (int) dbVal(
    "SELECT COALESCE(SUM(oi.quantity), 0)
     FROM order_items oi JOIN orders o ON o.id = oi.order_id
     WHERE oi.product_id = ? AND o.status = 'completed'",
    [(int) $product['id']]
);

$buyer = currentUser();

$customer = canShop($buyer);

// Nguoi ban khong tu mua hang cua chinh minh
$own = $customer && (int) $product['seller_id'] === (int) $buyer['id'];

$favorite = $customer && isFavorite(
    (int) $buyer['id'],
    (int) $product['id']
);

// Khach chua dang nhap: dang nhap xong thi quay lai dung san pham nay
if (!$buyer) {
    $_SESSION['after_login'] = $_SERVER['REQUEST_URI'];
}

$canBuy = $product['stock'] > 0 && (!$buyer || $customer) && !$own;

// Voucher giam nhieu nhat khi mua 1 san pham, tinh rieng cho tung muc gia.
// Chi hien khi nguoi xem mua duoc san pham va co ma dung duoc ngay;
// ma lam gia con 0 dong thi bo qua
$vouchers = [];

foreach ($canBuy ? array_unique($prices) : [] as $price) {

    foreach (voucherChoices($buyer['id'] ?? 0, [[
        'seller_id' => $product['seller_id'],
        'line_total' => $price
    ]]) as $choice) {

        if ($choice['discount'] > 0 && $choice['discount'] < $price) {
            $vouchers[$price] = [
                'price' => money($price - $choice['discount']),
                'code' => $choice['code']
            ];
            break;
        }
    }
}

// Nhieu muc gia thi cho khach chon phan loai roi moi hien voucher
$bestVoucher = $manyPrices ? null : ($vouchers[$prices[0]] ?? null);

$freeShipMin = (int) setting('ship_free_min', '500000');
$freeShip = min($prices) >= $freeShipMin;

$shipping = shippingOptions()['standard'][1];

$message = takeShopMessage();

require __DIR__ . '/../giao_dien_chung/header.php';

?>

<main class="container">

    <!-- DUONG DAN DIEU HUONG -->

    <div class="breadcrumb">
        <a href="<?= url() ?>">Trang chủ</a>
        &nbsp; / &nbsp;
        <a href="<?= url('index.php?category=' . $product['category_id']) ?>"><?= e($product['category_name']) ?></a>
        &nbsp; / &nbsp;
        <?= e($product['name']) ?>
    </div>

    <?php if ($message): ?>
        <div class="alert <?= $message['error'] ? 'alert-error' : 'alert-success' ?>">
            <?= e($message['text']) ?>
        </div>
    <?php endif; ?>

    <section class="pd-card">

        <!-- ========================================
             1. ANH SAN PHAM
        ======================================== -->

        <div class="pd-photos">

            <div class="pd-main" style="view-transition-name: sp-<?= (int) $product['id'] ?>">

                <?php if ($gallery): ?>
                    <img id="mainPhoto" src="<?= e(reset($gallery)) ?>"
                         alt="<?= e($product['name']) ?>">
                <?php else: ?>
                    <span class="placeholder">Đang cập nhật ảnh</span>
                <?php endif; ?>

            </div>

            <?php if (count($gallery) > 1): ?>

                <div class="pd-thumbs">

                    <button type="button" data-photo-step="-1" aria-label="Ảnh trước">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>

                    <div class="pd-strip">
                        <?php foreach (array_values($gallery) as $n => $path): ?>
                            <button type="button" data-photo="<?= e($path) ?>"
                                    class="<?= $n === 0 ? 'is-on' : '' ?>"
                                    aria-label="Ảnh <?= $n + 1 ?>">
                                <img src="<?= e($path) ?>" alt="">
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <button type="button" data-photo-step="1" aria-label="Ảnh sau">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>

                </div>

            <?php endif; ?>

            <!-- YEU THICH -->

            <?php if ($customer): ?>

                <form method="POST" class="pd-favorite"
                      action="<?= url('frontend/products/yeuthich.php') ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="product_id"
                           value="<?= (int) $product['id'] ?>">
                    <input type="hidden" name="return" value="detail">
                    <button type="submit" name="action"
                            value="<?= $favorite ? 'remove' : 'add' ?>"
                            class="<?= $favorite ? 'is-favorite' : '' ?>">
                        <i class="<?= $favorite ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i>
                        <?= $favorite ? 'Đã yêu thích' : 'Thêm vào yêu thích' ?>
                    </button>
                </form>

            <?php endif; ?>

        </div>

        <!-- ========================================
             2. THONG TIN VA MUA HANG
        ======================================== -->

        <div class="pd-info">

            <h1>
                <?php if ($product['featured']): ?>
                    <span class="hot-tag">Nổi bật</span>
                <?php endif; ?>
                <?= e($product['name']) ?>
            </h1>

            <div class="pd-meta">

                <?php if ((int) $rating['total'] > 0): ?>
                    <a href="#reviews">
                        <b><?= number_format((float) $rating['average'], 1, ',', '.') ?></b>
                        <?= stars($rating['average']) ?>
                    </a>
                    <a href="#reviews"><b><?= (int) $rating['total'] ?></b> <span>đánh giá</span></a>
                <?php else: ?>
                    <span>Chưa có đánh giá</span>
                <?php endif; ?>

                <span><span>Đã bán</span> <b><?= $sold ?></b></span>

            </div>

            <!-- GIA -->

            <div class="pd-price">

                <strong id="priceNow"><?= $manyPrices
                    ? money(min($prices)) . ' - ' . money(max($prices))
                    : money($prices[0]) ?></strong>

                <?php if ($percent > 0): ?>
                    <!-- Gia cu chi di voi gia chung, chua chon phan loai thi an -->
                    <?php $hideOld = $manyPrices || $prices[0] !== (int) $product['price']; ?>
                    <del data-old <?= $hideOld ? 'style="display: none"' : '' ?>><?= money($product['old_price']) ?></del>
                    <b data-old <?= $hideOld ? 'style="display: none"' : '' ?>>-<?= $percent ?>%</b>
                <?php endif; ?>

                <?php if ($vouchers): ?>
                    <p id="voucherLine" <?= $bestVoucher ? '' : 'style="display: none"' ?>>
                        <i class="fa-solid fa-ticket"></i>
                        <span>Giá sau voucher</span>
                        <b id="voucherPrice"><?= e($bestVoucher['price'] ?? '') ?></b>
                        <span>khi nhập mã</span>
                        <code id="voucherCode" translate="no"><?= e($bestVoucher['code'] ?? '') ?></code>
                    </p>
                <?php endif; ?>

            </div>

            <dl class="pd-rows">

                <!-- VAN CHUYEN -->

                <div>
                    <dt>Vận chuyển</dt>
                    <dd>
                        <i class="fa-solid fa-truck"></i>
                        <span data-ship="free" <?= $freeShip ? '' : 'style="display: none"' ?>>Miễn phí giao tiêu chuẩn</span>
                        <span data-ship="paid" <?= $freeShip ? 'style="display: none"' : '' ?>>Phí giao tiêu chuẩn <?= money($shipping) ?></span>
                        <small data-ship="paid" <?= $freeShip ? 'style="display: none"' : '' ?>>Miễn phí giao hàng đơn từ <?= money($freeShipMin) ?></small>
                    </dd>
                </div>

                <!-- CAM KET: lay tu cau hinh cua website -->

                <div>
                    <dt>An tâm mua sắm</dt>
                    <dd>
                        <i class="fa-solid fa-shield-halved"></i>
                        <span>Đổi trả trong <?= (int) setting('return_days', '15') ?> ngày</span>
                        <?php if (setting('pay_cod', '1') === '1'): ?>
                            <small>Thanh toán khi nhận hàng</small>
                        <?php endif; ?>
                    </dd>
                </div>

            </dl>

            <?php if ($canBuy): ?>

                <form method="POST" id="buyForm" class="pd-buy"
                      action="<?= url('frontend/shopping/giohang.php') ?>">

                    <?= csrfField() ?>

                    <input type="hidden" name="product_id"
                           value="<?= (int) $product['id'] ?>">

                    <div class="pd-choose" id="chooseBox">

                        <?php if ($variants): ?>

                            <div class="pd-line" id="variantLine" role="radiogroup" aria-label="Phân loại">

                                <span>Phân loại</span>

                                <div class="pd-chips">

                                    <?php foreach ($variants as $v): ?>

                                        <?php $photo = productImage($v['image']); ?>

                                        <label>
                                            <input type="radio" name="variant_id" required
                                                   value="<?= (int) $v['id'] ?>"
                                                   data-stock="<?= (int) $v['stock'] ?>"
                                                   data-price="<?= $v['price'] ?>"
                                                   data-photo="<?= e($photo ?? '') ?>"
                                                   data-name="<?= e($v['name']) ?>"
                                                   <?= $v['stock'] > 0 ? '' : 'disabled' ?>>
                                            <span>
                                                <?php if ($photo): ?>
                                                    <img src="<?= e($photo) ?>" alt="">
                                                <?php endif; ?>
                                                <?= e($v['name']) ?>
                                            </span>
                                        </label>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        <?php endif; ?>

                        <div class="pd-line">

                            <label for="buyQuantity">Số lượng</label>

                            <div class="pd-quantity">

                                <div class="quantity-control">
                                    <button type="button" data-step="-1"
                                            aria-label="Giảm số lượng">−</button>
                                    <input type="number" name="quantity"
                                           id="buyQuantity" min="1"
                                           max="<?= min(999, (int) $product['stock']) ?>"
                                           value="1" required>
                                    <button type="button" data-step="1"
                                            aria-label="Tăng số lượng">+</button>
                                </div>

                                <span id="stockText">Còn <?= (int) $product['stock'] ?> sản phẩm</span>

                            </div>

                        </div>

                        <p class="pd-error" id="chooseError" role="alert" hidden>
                            Vui lòng chọn phân loại hàng
                        </p>

                    </div>

                    <div class="pd-buttons">

                        <?php if ($customer): ?>

                            <button type="submit" name="action" value="add"
                                    class="btn btn-cart">
                                <i class="fa-solid fa-cart-plus"></i>
                                Thêm vào giỏ hàng
                            </button>

                            <button type="submit" name="action" value="buy"
                                    class="btn btn-primary">
                                <span>Mua ngay
                                    <strong id="purchaseTotal"
                                            data-price="<?= min($prices) ?>">
                                        <?= money(min($prices)) ?></strong></span>
                            </button>

                        <?php else: ?>

                            <a class="btn btn-primary"
                               href="<?= url('frontend/dang_nhap/login.php') ?>">
                                Đăng nhập để mua hàng
                            </a>

                        <?php endif; ?>

                    </div>

                </form>

            <?php elseif ($own): ?>

                <div class="detail-note">
                    Đây là sản phẩm của shop bạn.
                    <a href="<?= url('frontend/products/quanlysanpham.php?edit=' . (int) $product['id']) ?>"><strong>Sửa sản phẩm</strong></a>
                </div>

            <?php elseif ($product['stock'] <= 0): ?>

                <div class="alert alert-error">Sản phẩm hiện đã hết hàng.</div>

            <?php else: ?>

                <div class="detail-note">
                    Tài khoản quản trị không dùng để mua hàng.
                </div>

            <?php endif; ?>

        </div>

    </section>

    <!-- ========================================
         3. CUA HANG
    ======================================== -->

    <?php if ($shop): ?>

        <section class="pd-shop">

            <?php if ($logo = productImage($shop['logo'])): ?>
                <img src="<?= e($logo) ?>" alt="">
            <?php else: ?>
                <span><i class="fa-solid fa-store"></i></span>
            <?php endif; ?>

            <div>
                <strong><?= e($shop['name']) ?></strong>
                <small><?= (int) dbVal(
                    "SELECT COUNT(*) FROM products p
                     JOIN categories c ON c.id = p.category_id
                     WHERE p.seller_id = ? AND " . visibleSql(),
                    [(int) $shop['seller_id']]
                ) ?> sản phẩm</small>
            </div>

            <a class="btn btn-outline"
               href="<?= url('frontend/products/cuahang.php?id=' . $shop['seller_id']) ?>">
                Xem shop
            </a>

        </section>

    <?php endif; ?>

    <!-- ========================================
         4. CHI TIET VA MO TA
    ======================================== -->

    <section class="pd-more">

        <h2>Chi tiết sản phẩm</h2>

        <dl>
            <div><dt>Danh mục</dt><dd><?= e($product['category_name']) ?></dd></div>
            <?php if ($product['brand'] !== null): ?>
                <div><dt>Thương hiệu</dt><dd translate="no"><?= e($product['brand']) ?></dd></div>
            <?php endif; ?>
            <div><dt>Tình trạng</dt><dd><?= conditionText($product['item_condition']) ?></dd></div>
            <?php $place = $shop ? $shop['province'] : setting('site_province'); ?>
            <?php if ($place): ?>
                <div><dt>Nơi bán</dt><dd translate="no"><?= e($place) ?></dd></div>
            <?php endif; ?>
            <div><dt>Mã sản phẩm</dt><dd><?= e($product['sku']) ?></dd></div>
            <div><dt>Kho</dt><dd id="stockDetail"><?= (int) $product['stock'] ?></dd></div>
        </dl>

        <h2>Mô tả sản phẩm</h2>

        <p><?= nl2br(e($product['description'])) ?></p>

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

<script>
(function () {

    // ----- Doi anh lon -----

    const main = document.getElementById('mainPhoto');
    const thumbs = Array.from(document.querySelectorAll('[data-photo][aria-label]'));

    function showPhoto(path) {

        if (!main || !path) return;

        main.src = path;

        thumbs.forEach(function (thumb) {

            const on = thumb.dataset.photo === path;

            thumb.classList.toggle('is-on', on);

            if (on) {
                thumb.parentElement.scrollTo({
                    left: thumb.offsetLeft - thumb.parentElement.clientWidth / 2 + 40,
                    behavior: 'smooth'
                });
            }
        });
    }

    thumbs.forEach(function (thumb) {
        ['click', 'mouseenter'].forEach(function (name) {
            thumb.addEventListener(name, function () {
                showPhoto(thumb.dataset.photo);
            });
        });
    });

    document.querySelectorAll('[data-photo-step]').forEach(function (arrow) {
        arrow.addEventListener('click', function () {

            const now = thumbs.findIndex(function (thumb) {
                return thumb.classList.contains('is-on');
            });

            const next = (now + Number(arrow.dataset.photoStep) + thumbs.length)
                % thumbs.length;

            showPhoto(thumbs[next].dataset.photo);
        });
    });

    // ----- Chon phan loai -----

    const form = document.getElementById('buyForm');

    if (!form) return;

    const box = document.getElementById('chooseBox');
    const error = document.getElementById('chooseError');
    const quantity = document.getElementById('buyQuantity');
    const stockText = document.getElementById('stockText');
    const variants = form.querySelectorAll('[name="variant_id"]');

    // Dung thong bao rieng thay cho thong bao cua trinh duyet
    form.noValidate = true;

    // ----- Gia theo phan loai -----

    const vouchers = <?= json_encode((object) $vouchers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    const basePrice = <?= (int) $product['price'] ?>;
    const freeShipMin = <?= $freeShipMin ?>;

    function show(selector, on) {
        document.querySelectorAll(selector).forEach(function (item) {
            item.style.display = on ? '' : 'none';
        });
    }

    function money(value) {
        return new Intl.NumberFormat('vi-VN').format(value) + ' ₫';
    }

    // radios: cac phan loai con phu hop. Cung mot gia thi hien gia do,
    // khac gia thi hien khoang gia
    function showPrice(radios) {

        const prices = radios.map(function (radio) { return Number(radio.dataset.price); });

        if (!prices.length) return;

        const low = Math.min(...prices);
        const high = Math.max(...prices);
        const voucher = low === high ? vouchers[low] : null;
        const total = document.getElementById('purchaseTotal');

        document.getElementById('priceNow').textContent = low === high
            ? money(low) : money(low) + ' - ' + money(high);

        show('[data-old]', low === high && low === basePrice);
        show('[data-ship="free"]', low >= freeShipMin);
        show('[data-ship="paid"]', low < freeShipMin);
        show('#voucherLine', Boolean(voucher));

        if (voucher) {
            document.getElementById('voucherPrice').textContent = voucher.price;
            document.getElementById('voucherCode').textContent = voucher.code;
        }

        if (total) total.dataset.price = low;
    }

    // Doi so ton dang hien va so luong mua toi da
    function showStock(stock) {

        quantity.max = Math.min(999, stock);
        quantity.value = Math.max(1, Math.min(Number(quantity.value) || 1, quantity.max));
        quantity.dispatchEvent(new Event('input', { bubbles: true }));

        stockText.textContent = 'Còn ' + stock + ' sản phẩm';
        document.getElementById('stockDetail').textContent = stock;
    }

    variants.forEach(function (radio) {
        radio.addEventListener('change', function () {

            box.classList.remove('is-wrong');
            error.hidden = true;

            showPrice([radio]);
            showStock(Number(radio.dataset.stock));

            showPhoto(radio.dataset.photo);
        });
    });

    // ----- Tach "Be - M" thanh hai hang Mau sac va Size -----
    // Chi tach khi moi phan loai deu viet dang "mau - size"

    const list = Array.from(variants, function (radio) {
        const parts = radio.dataset.name.split(' - ');
        return {
            radio: radio, color: (parts[0] || '').trim(), size: (parts[1] || '').trim(),
            stock: Number(radio.dataset.stock), ok: parts.length === 2
        };
    });

    if (list.length && list.every(function (v) { return v.ok && v.color && v.size; })) {

        const english = document.documentElement.lang === 'en';
        const line = document.getElementById('variantLine');
        const chosen = { color: '', size: '' };

        function sum(items) {
            return items.reduce(function (total, v) { return total + v.stock; }, 0);
        }

        function addRow(kind, title) {

            const row = document.createElement('div');
            const label = document.createElement('span');
            const chips = document.createElement('div');

            row.className = 'pd-line';
            row.setAttribute('role', 'radiogroup');
            row.setAttribute('aria-label', title);
            label.textContent = title;
            chips.className = 'pd-chips';
            chips.translate = false;

            new Set(list.map(function (v) { return v[kind]; })).forEach(function (name) {

                const chip = document.createElement('label');
                const input = document.createElement('input');
                const text = document.createElement('span');
                const photo = kind === 'color' && list.find(function (v) {
                    return v.color === name && v.radio.dataset.photo;
                });

                input.type = 'radio';
                input.name = 'pick_' + kind;
                input.value = name;

                if (photo) {
                    const image = document.createElement('img');
                    image.src = photo.radio.dataset.photo;
                    image.alt = '';
                    text.append(image);
                }

                text.append(name);
                chip.append(input, text);
                chips.append(chip);

                input.addEventListener('change', function () {
                    chosen[kind] = name;
                    update(kind);
                });
            });

            row.append(label, chips);
            line.before(row);

            return chips;
        }

        // Ten hang thu hai tuy mat hang: size, dung luong, dung tich hay loai khac
        function optionTitle() {

            const every = function (pattern) {
                return list.every(function (v) { return pattern.test(v.size); });
            };

            if (every(/^(\d{2}|XS|S|M|L|XL|XXL|XXXL|Freesize)$/i)) return 'Size';
            if (every(/^\d+\s?(GB|TB)$/i)) return english ? 'Storage' : 'Dung lượng';
            if (every(/^\d+\s?(ml|l)$/i)) return english ? 'Volume' : 'Dung tích';

            return english ? 'Type' : 'Loại';
        }

        const rows = {
            color: addRow('color', english ? 'Colour' : 'Màu sắc'),
            size: addRow('size', optionTitle())
        };

        // Mo di size het hang cua mau dang chon, mau het hang thi khong bam duoc
        function refresh() {

            rows.color.querySelectorAll('input').forEach(function (input) {
                input.disabled = sum(list.filter(function (v) {
                    return v.color === input.value;
                })) === 0;
            });

            rows.size.querySelectorAll('input').forEach(function (input) {
                input.disabled = sum(list.filter(function (v) {
                    return v.size === input.value &&
                        (!chosen.color || v.color === chosen.color);
                })) === 0;

                if (input.disabled && input.checked) {
                    input.checked = false;
                    chosen.size = '';
                }
            });
        }

        function update(kind) {

            refresh();

            const match = list.filter(function (v) {
                return (!chosen.color || v.color === chosen.color) &&
                    (!chosen.size || v.size === chosen.size);
            });

            box.classList.remove('is-wrong');
            error.hidden = true;

            if (chosen.color && chosen.size) {

                // Du ca hai: chon dung phan loai de dua vao gio
                match[0].radio.checked = true;
                match[0].radio.dispatchEvent(new Event('change'));

            } else {

                // Moi chon mot: hien tong ton cua mau hoac size do
                variants.forEach(function (radio) { radio.checked = false; });
                showPrice(match.map(function (v) { return v.radio; }));
                showStock(sum(match));

                const photo = match.find(function (v) { return v.radio.dataset.photo; });

                if (kind === 'color' && photo) {
                    showPhoto(photo.radio.dataset.photo);
                }
            }
        }

        line.style.display = 'none';
        refresh();
    }

    form.addEventListener('submit', function (event) {

        if (variants.length && !form.querySelector('[name="variant_id"]:checked')) {

            event.preventDefault();
            box.classList.add('is-wrong');
            error.hidden = false;
            box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });

        } else if (!quantity.reportValidity()) {

            event.preventDefault();
        }
    });

})();
</script>

<?php require __DIR__ . '/../giao_dien_chung/footer.php'; ?>