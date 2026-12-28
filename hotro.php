<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================
// TRANG HO TRO: loi tat, cau hoi thuong gap, lien he
// So ngay doi tra va phi giao lay tu Admin > Cau hinh
// ========================================

$days = (int) setting('return_days', '15');
$ship = shippingOptions();

// Loi tat: [duong dan, bieu tuong, ten, mo ta]
$shortcuts = [
    ['frontend/shopping/donhang.php', 'fa-box-open', 'Đơn hàng của tôi', 'Xem tình trạng và mã vận đơn'],
    ['frontend/shopping/yeucau.php', 'fa-rotate-left', 'Yêu cầu đã gửi', 'Theo dõi hủy đơn, đổi trả'],
    ['frontend/account/taikhoan.php?trang=vi', 'fa-wallet', 'Ví của tôi', 'Xem tiền hoàn và lịch sử ví'],
    ['frontend/shopping/chinhsach.php', 'fa-file-lines', 'Chính sách bán hàng', 'Quy định mua bán của website']
];

// Admin khong mua hang nen khong co vi va yeu cau rieng
if ((currentUser()['role'] ?? '') === 'admin') {
    $shortcuts = [$shortcuts[0], $shortcuts[3]];
}

// Cau hoi: [nhom, [[cau hoi, tra loi], ...]]
$groups = [

    ['Đơn hàng và giao hàng', [
        ['Làm sao xem đơn hàng của tôi đang ở đâu?',
            'Vào Đơn hàng của tôi, bấm Xem đơn. Khi người bán đã bàn giao, bạn sẽ thấy đơn vị vận chuyển và mã vận đơn.'],
        ['Phí giao hàng là bao nhiêu?',
            'Giao tiêu chuẩn ' . money($ship['standard'][1]) . ', giao nhanh ' . money($ship['express'][1])
            . '. Đơn từ ' . money(setting('ship_free_min', '500000')) . ' được miễn phí giao tiêu chuẩn.'],
        ['Tôi muốn hủy đơn thì làm thế nào?',
            'Mở đơn hàng rồi bấm nút hủy. Chỉ hủy được khi đơn chưa giao cho đơn vị vận chuyển.']
    ]],

    ['Đổi trả và hoàn tiền', [
        ['Tôi được đổi trả trong bao lâu?',
            'Trong ' . $days . ' ngày kể từ khi hàng được giao đến nơi. Mở đơn hàng rồi bấm Đổi trả hoặc cần hỗ trợ.'],
        ['Tiền hoàn về đâu?',
            'Khi yêu cầu được duyệt, tiền đã thanh toán được hoàn vào ví của bạn trên website. Bạn dùng ví để trả cho đơn sau.']
    ]],

    ['Tài khoản', [
        ['Tôi quên mật khẩu thì làm sao?',
            'Ở trang Đăng nhập, bấm Quên mật khẩu, nhập email đã đăng ký rồi làm theo hướng dẫn.'],
        ['Làm sao thêm hoặc sửa địa chỉ nhận hàng?',
            'Bấm vào tên của bạn ở góc trên, chọn mục Địa chỉ. Bạn có thể lưu nhiều địa chỉ và chọn khi đặt hàng.'],
        ['Tôi muốn bán hàng thì đăng ký ở đâu?',
            'Bấm Trở thành người bán ở góc trên bên trái và gửi thông tin cửa hàng. Quản trị viên duyệt xong là bạn bán được, vẫn mua hàng như bình thường.']
    ]]
];

// Lien he: chi hien muc da dien trong Cau hinh
$phone = setting('site_phone');
$email = setting('site_email');
$address = setting('site_address');

pageStart('Hỗ trợ', 'Tìm câu trả lời nhanh hoặc liên hệ với chúng tôi.');
?>

<nav class="help-links" aria-label="Lối tắt hỗ trợ">
    <?php foreach ($shortcuts as [$path, $icon, $label, $text]): ?>
        <a href="<?= e(url($path)) ?>">
            <i class="fa-solid <?= $icon ?>"></i>
            <strong><?= $label ?></strong>
            <small><?= $text ?></small>
        </a>
    <?php endforeach; ?>
</nav>

<div class="help-layout">

    <section class="manage-panel">

        <h2>Câu hỏi thường gặp</h2>

        <?php foreach ($groups as [$title, $questions]): ?>

            <h3><?= $title ?></h3>

            <?php foreach ($questions as [$question, $answer]): ?>
                <details class="help-item">
                    <summary><?= $question ?></summary>
                    <p><?= e($answer) ?></p>
                </details>
            <?php endforeach; ?>

        <?php endforeach; ?>

    </section>

    <section class="manage-panel help-contact">

        <h2>Liên hệ</h2>

        <?php if ($phone !== ''): ?>
            <p><i class="fa-solid fa-phone"></i>
                <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $phone)) ?>"><?= e($phone) ?></a></p>
        <?php endif; ?>

        <?php if ($email !== ''): ?>
            <p><i class="fa-solid fa-envelope"></i>
                <a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></p>
        <?php endif; ?>

        <?php if ($address !== ''): ?>
            <p><i class="fa-solid fa-location-dot"></i> <span><?= e($address) ?></span></p>
        <?php endif; ?>

        <?php if ($phone . $email . $address === ''): ?>
            <p>Thông tin liên hệ đang được cập nhật.</p>
        <?php endif; ?>

        <div class="help-order">
            <strong>Cần hỗ trợ về một đơn hàng?</strong>
            <span>Mở đơn đó để gửi yêu cầu, chúng tôi sẽ thấy ngay đơn bạn cần giúp.</span>
            <a class="btn btn-primary" href="<?= e(url('frontend/shopping/donhang.php')) ?>">Chọn đơn hàng</a>
        </div>

    </section>

</div>

<?php pageEnd(); ?>