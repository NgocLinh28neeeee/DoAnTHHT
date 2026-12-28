<?php

require_once __DIR__ . '/../../backend/xu_ly_chung/functions.php';

// ========================================
// TRANG HO TRO
//   Loi tat, cau hoi thuong gap, nut Can ho tro, lien he: ai cung xem duoc
//   ?order=...  gui yeu cau huy, doi tra cho mot don
//   ?gui=1      mo san khung Can ho tro
// Gui yeu cau va xem yeu cau da gui thi phai dang nhap
// ========================================

$user = currentUser();

if ($user || $_SERVER['REQUEST_METHOD'] === 'POST' ||
    getInt('order') > 0 || getStr('gui') === '1') {
    $user = requireRole('customer');
}

$userId = (int) ($user['id'] ?? 0);

// Van de khach chon duoc khi bam "Can ho tro" (khong can don hang)
$helpTopics = [
    'Đơn hàng, giao hàng', 'Thanh toán, ví', 'Sản phẩm, cửa hàng',
    'Tài khoản, mật khẩu', 'Bán hàng', 'Lỗi website', 'Vấn đề khác'
];

// Ly do hay gap cua tung loai yeu cau, khach bam chon. Muon them bot thi sua o day
$reasonList = [
    'cancel' => [
        'Muốn đổi địa chỉ hoặc số điện thoại nhận hàng', 'Muốn đổi sản phẩm, màu hoặc size',
        'Đặt nhầm hoặc trùng đơn', 'Tìm thấy giá tốt hơn ở nơi khác', 'Không còn nhu cầu mua'
    ],
    'return' => [
        'Hàng bị lỗi hoặc hư hỏng', 'Giao sai sản phẩm, màu hoặc size', 'Thiếu hàng hoặc phụ kiện',
        'Hàng khác với mô tả', 'Nghi ngờ hàng giả, hàng nhái', 'Không vừa hoặc không phù hợp'
    ],
    'payment' => [
        'Đã chuyển tiền nhưng đơn chưa cập nhật', 'Chuyển sai số tiền',
        'Bị trừ tiền hai lần', 'Không mở được trang thanh toán'
    ]
];

handlePost(function ($action) use ($userId, $helpTopics, $reasonList) {

    // ---- Can ho tro: chi chon van de va viet ly do ----

    if ($action === 'help') {

        $topic = postText('topic');
        $reason = postText('reason');

        // Giu lai chu da go neu co loi
        $_SESSION['help_draft'] = [$topic, $reason];

        if (!in_array($topic, $helpTopics, true)) {
            throw new DomainException('Hãy chọn vấn đề bạn cần hỗ trợ.');
        }

        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) {
            throw new DomainException('Lý do phải từ 10 đến 1000 ký tự.');
        }

        if ((int) dbVal(
            "SELECT COUNT(*) FROM support_requests
             WHERE user_id = ? AND order_id = 0 AND status = 'pending'", [$userId]
        ) >= 5) {
            throw new DomainException('Bạn đang có 5 yêu cầu chờ trả lời. Vui lòng đợi phản hồi.');
        }

        // order_id = 0: khong gan voi don hang nao
        dbRun(
            "INSERT INTO support_requests (order_id, user_id, type, reason)
             VALUES (0, ?, ?, ?)",
            [$userId, $topic, $reason]
        );

        unset($_SESSION['help_draft']);

        return 'Đã gửi yêu cầu. Chúng tôi sẽ phản hồi tại trang này.';
    }

    if ($action !== 'create') {
        return null;
    }

    $type = postText('type');
    $reason = postText('reason');
    $sellerId = postInt('seller_id');

    // Ly do chon san phai nam trong danh sach cua dung loai yeu cau.
    // Phan khach viet them duoc noi vao sau
    $pick = postText('reason_pick');

    if ($pick !== '') {

        if (!in_array($pick, $reasonList[$type] ?? [], true)) {
            throw new DomainException('Hãy chọn lại lý do.');
        }

        $reason = $pick . ($reason !== '' ? '. ' . $reason : '');
    }

    if (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) {
        throw new DomainException('Lý do phải từ 10 đến 1000 ký tự.');
    }

    // Kiem tra quyen so huu: don phai thuoc tai khoan nay
    $order = dbRow(
        "SELECT * FROM orders WHERE id = ? AND user_id = ? FOR UPDATE",
        [postInt('order_id'), $userId]
    );

    if (!$order) {
        throw new DomainException('Không tìm thấy đơn hàng của bạn.');
    }

    $orderId = (int) $order['id'];

    $parts = dbAll(
        "SELECT seller_id, status, updated_at FROM order_fulfilments
         WHERE order_id = ?",
        [$orderId]
    );

    if ($sellerId > 0 && !in_array(
        $sellerId,
        array_map('intval', array_column($parts, 'seller_id')),
        true
    )) {
        throw new DomainException('Cửa hàng không thuộc đơn hàng này.');
    }

    if ($type === 'cancel') {

        $sellerId = 0;

        $sent = array_intersect(
            array_column($parts, 'status'),
            ['shipping', 'completed']
        );

        if (!in_array($order['status'], ['pending', 'confirmed'], true) || $sent) {
            throw new DomainException('Đơn đã giao đi, không thể yêu cầu hủy.');
        }

        if ($order['payment_method'] === 'online' &&
            $order['payment_status'] !== 'paid') {
            throw new DomainException(
                'Đơn chưa thanh toán: hãy hủy ngay tại trang thanh toán.'
            );
        }

    } elseif ($type === 'return') {

        $days = (int) setting('return_days', '15');

        // Cua hang da giao den noi (khach chua can bam nhan) la duoc doi tra
        $inTime = dbVal(
            "SELECT MIN(status = 'completed') = 1
                AND MIN(updated_at) >= NOW() - INTERVAL ? DAY
             FROM order_fulfilments
             WHERE order_id = ? AND (? = 0 OR seller_id = ?)",
            [$days, $orderId, $sellerId, $sellerId]
        );

        if ($order['status'] === 'cancelled' || !$inTime) {
            throw new DomainException(
                'Chỉ đổi trả hàng đã giao trong vòng ' . $days . ' ngày.'
            );
        }

    } elseif ($type === 'payment') {

        $sellerId = 0;

        if ($order['payment_method'] !== 'online') {
            throw new DomainException('Đơn này không thanh toán trực tuyến.');
        }

    } else {

        return null;
    }

    $open = dbVal(
        "SELECT COUNT(*) FROM support_requests
         WHERE order_id = ? AND (
            (type = ? AND status = 'pending')
            OR (? <> 'payment' AND status IN ('approved', 'refunded')
                AND (seller_id = 0 OR ? = 0 OR seller_id = ?)))",
        [$orderId, $type, $type, $sellerId, $sellerId]
    );

    if ((int) $open > 0) {
        throw new DomainException('Đơn này đã có yêu cầu đang hoặc đã xử lý.');
    }

    dbRun(
        "INSERT INTO support_requests
            (order_id, user_id, seller_id, type, reason, refund_amount)
         VALUES (?, ?, ?, ?, ?, ?)",
        [
            $orderId, $userId, $sellerId, $type, $reason,
            $type === 'payment' ? 0 : refundAmount($order, $sellerId)
        ]
    );

    return 'Đã gửi yêu cầu. Chúng tôi sẽ phản hồi tại trang này.';

}, 'frontend/shopping/yeucau.php');

// Don hang duoc chon san
$order = null;

if (getInt('order') > 0) {

    $order = dbRow(
        "SELECT * FROM orders WHERE id = ? AND user_id = ?",
        [getInt('order'), $userId]
    );

    if (!$order) {
        abortPage(404, 'Không tìm thấy đơn hàng.');
    }
}

[$requests, $hasNext] = paginate(
    "SELECT r.*, o.order_code, COALESCE(s.name, 'Toàn bộ đơn') AS shop_name
     FROM support_requests r
     LEFT JOIN orders o ON o.id = r.order_id
     LEFT JOIN shops s ON s.seller_id = r.seller_id
     WHERE r.user_id = ? ORDER BY r.id DESC",
    [$userId]
);

$draft = $_SESSION['help_draft'] ?? ['', ''];
$helpOpen = getStr('gui') === '1' || isset($_SESSION['help_draft']);
unset($_SESSION['help_draft']);

$days = (int) setting('return_days', '15');
$ship = shippingOptions();

// Loi tat: [duong dan, bieu tuong, ten, mo ta]
$shortcuts = [
    ['frontend/shopping/donhang.php', 'fa-box-open', 'Đơn hàng của tôi', 'Xem tình trạng và mã vận đơn'],
    ['frontend/shopping/yeucau.php#da-gui', 'fa-rotate-left', 'Yêu cầu đã gửi', 'Theo dõi hủy đơn, đổi trả, hỗ trợ'],
    ['frontend/account/taikhoan.php?trang=vi', 'fa-wallet', 'Ví của tôi', 'Xem tiền hoàn và lịch sử ví'],
    ['frontend/shopping/chinhsach.php', 'fa-file-lines', 'Chính sách bán hàng', 'Quy định mua bán của website']
];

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

if ($order) {
    pageStart('Yêu cầu hỗ trợ', 'Hủy đơn, đổi trả hoàn tiền và hỗ trợ thanh toán.');
} else {
    pageStart('Hỗ trợ', 'Tìm câu trả lời nhanh hoặc gửi yêu cầu cho chúng tôi.');
}
?>

<?php $types = $order ? requestTypes($order) : []; ?>

<?php if ($order && !$types): ?>

    <div class="detail-note">
        Đơn này hiện chưa gửi được yêu cầu mới. Đơn chưa giao thì hủy được,
        đơn đã giao đến nơi thì đổi trả được.
    </div>

<?php elseif ($order): ?>

    <section class="manage-panel">

        <h2>Gửi yêu cầu cho đơn <?= e($order['order_code']) ?></h2>

        <form method="POST">

            <?= csrfField() ?>

            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">

            <div class="manage-form-grid">

                <div class="form-group">
                    <label for="type">Bạn cần gì?</label>
                    <select name="type" id="type">
                        <?php foreach ($types as $t): ?>
                            <option value="<?= $t ?>"
                                <?= getStr('type') === $t ? 'selected' : '' ?>>
                                <?= e(requestTypeText($t)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="seller">Áp dụng cho</label>
                    <select name="seller_id" id="seller">
                        <option value="0">Toàn bộ đơn</option>
                        <?php foreach (dbAll(
                            "SELECT f.seller_id, s.name FROM order_fulfilments f
                             JOIN shops s ON s.seller_id = f.seller_id
                             WHERE f.order_id = ?",
                            [(int) $order['id']]
                        ) as $s): ?>
                            <option value="<?= (int) $s['seller_id'] ?>"
                                <?= getInt('seller') === (int) $s['seller_id']
                                    ? 'selected' : '' ?>>
                                Hàng của <?= e($s['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small>Chọn cửa hàng chỉ dùng cho yêu cầu đổi trả.</small>
                </div>

                <div class="form-group full-width">

                    <label for="reason">Lý do</label>

                    <!-- LY DO CO SAN: chi hien danh sach cua loai yeu cau dang chon -->

                    <?php $firstType = in_array(getStr('type'), $types, true) ? getStr('type') : reset($types); ?>

                    <?php foreach ($types as $t): ?>
                        <div class="pd-chips reason-list" role="radiogroup" aria-label="Lý do"
                             data-type="<?= $t ?>" <?= $t === $firstType ? '' : 'style="display: none"' ?>>
                            <?php foreach ($reasonList[$t] as $text): ?>
                                <label><input type="radio" name="reason_pick" value="<?= $text ?>"><span><?= $text ?></span></label>
                            <?php endforeach; ?>
                            <label><input type="radio" name="reason_pick" value=""><span>Lý do khác</span></label>
                        </div>
                    <?php endforeach; ?>

                    <textarea name="reason" id="reason" rows="3" maxlength="900"
                              placeholder="Chọn một lý do ở trên hoặc tự viết tại đây"></textarea>

                    <p class="field-error" id="reasonError" role="alert" hidden></p>

                </div>

            </div>

            <div class="detail-note">
                <i class="fa-solid fa-wallet"></i>
                Nếu được duyệt, tiền đã thanh toán sẽ hoàn vào ví của bạn trên website.
            </div>

            <button class="btn btn-primary" name="action" value="create">
                Gửi yêu cầu
            </button>

        </form>

        <style>
        .reason-list { margin-bottom: 12px; }
        .form-group .reason-list label { margin: 0; font-weight: 400; }
        .form-group .reason-list input { width: 1px; height: 1px; min-height: 0; margin: 0; padding: 0; }
        #reasonError { margin-top: 8px; color: var(--danger); font-size: 14px; }
        </style>

        <script>
        (function () {

            const type = document.getElementById('type');
            const form = type.form;
            const note = document.getElementById('reason');
            const error = document.getElementById('reasonError');
            const english = document.documentElement.lang === 'en';

            function picked() {
                return form.querySelector('[name="reason_pick"]:checked');
            }

            function showNote() {

                const pick = picked();

                error.hidden = true;
                note.placeholder = !pick
                    ? (english ? 'Pick a reason above or write your own here'
                        : 'Chọn một lý do ở trên hoặc tự viết tại đây')
                    : pick.value
                        ? (english ? 'Add more details (optional)' : 'Viết thêm chi tiết (không bắt buộc)')
                        : (english ? 'Write your reason here' : 'Viết lý do của bạn tại đây');
            }

            // Doi loai yeu cau thi doi danh sach ly do, bo ly do da chon
            function showList() {

                form.querySelectorAll('.reason-list').forEach(function (list) {
                    list.style.display = list.dataset.type === type.value ? '' : 'none';
                });

                if (picked()) picked().checked = false;

                showNote();
            }

            type.addEventListener('change', showList);
            note.addEventListener('input', function () { error.hidden = true; });

            form.querySelectorAll('[name="reason_pick"]').forEach(function (radio) {
                radio.addEventListener('change', function () {
                    showNote();
                    if (!radio.value) note.focus();
                });
            });

            showList();

            form.addEventListener('submit', function (event) {

                const pick = picked();

                if ((pick && pick.value) || note.value.trim().length >= 10) return;

                event.preventDefault();
                error.textContent = english
                    ? 'Pick a reason, or write at least 10 characters.'
                    : 'Hãy chọn một lý do, hoặc tự viết ít nhất 10 ký tự.';
                error.hidden = false;
                note.focus();
            });

        })();
        </script>

    </section>

<?php else: ?>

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

    <div>

    <section class="manage-panel help-ask">

        <h2>Bạn cần giúp gì?</h2>
        <p>Chọn vấn đề và viết lý do, chúng tôi sẽ trả lời ngay trên trang này.</p>

        <?php if (!$user): ?>

            <a class="btn btn-primary" href="<?= e(url('frontend/shopping/yeucau.php?gui=1')) ?>">Cần hỗ trợ</a>

        <?php else: ?>

        <!-- CAN HO TRO: bam nut, chon van de, viet ly do, gui -->

        <details class="help-form" <?= $helpOpen ? 'open' : '' ?>>

            <summary class="btn btn-primary">Cần hỗ trợ</summary>

            <form method="POST">

                <?= csrfField() ?>

                <div class="form-group">
                    <label for="topic">Bạn cần hỗ trợ về việc gì?</label>
                    <select name="topic" id="topic" required>
                        <option value="">Chọn vấn đề</option>
                        <?php foreach ($helpTopics as $topic): ?>
                            <option value="<?= $topic ?>" <?= $draft[0] === $topic ? 'selected' : '' ?>><?= $topic ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="reason">Lý do</label>
                    <textarea name="reason" id="reason" rows="4" minlength="10" maxlength="1000"
                              placeholder="Mô tả rõ vấn đề bạn gặp" required><?= e($draft[1]) ?></textarea>
                </div>

                <button class="btn btn-primary" name="action" value="help">Gửi yêu cầu</button>

            </form>

        </details>

        <?php endif; ?>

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

    </section>

    </div>

</div>

<?php endif; ?>

<?php if ($user): ?>

<section class="manage-panel" id="da-gui">

    <h2>Yêu cầu đã gửi</h2>

    <div class="table-wrap">
        <table class="manage-table">
            <thead>
                <tr><th>Đơn hàng</th><th>Yêu cầu</th><th>Lý do</th>
                    <th>Số tiền hoàn</th><th>Trạng thái</th></tr>
            </thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td><?php if ($r['order_code']): ?>
                            <a href="<?= url('frontend/shopping/donhang.php?id=' . $r['order_id']) ?>">
                                <strong><?= e($r['order_code']) ?></strong></a>
                        <?php else: ?>
                            <span>Không gắn đơn hàng</span>
                        <?php endif; ?>
                        <br><small><?= e($r['created_at']) ?></small></td>
                    <td><?= e(requestTypeText($r['type'])) ?>
                        <?php if ($r['order_code']): ?>
                            <br><small><?= e($r['shop_name']) ?></small>
                        <?php endif; ?></td>
                    <td><?= e($r['reason']) ?>
                        <?php foreach (['seller_note' => 'Người bán', 'admin_note' => 'Quản trị viên'] as $k => $who): ?>
                            <?php if ($r[$k]): ?>
                                <br><small><?= $who ?>: <?= e($r[$k]) ?></small>
                            <?php endif; ?>
                        <?php endforeach; ?></td>
                    <td><?= $r['refund_amount'] > 0 ? money($r['refund_amount']) : 'Không' ?>
                        <?php if (strpos((string) $r['refund_ref'], 'REFUND-') === 0 && dbVal(
                            "SELECT 1 FROM wallet_logs WHERE ref = ?", [$r['refund_ref']]
                        )): ?>
                            <br><a class="wallet-link" href="<?= url('frontend/account/taikhoan.php?trang=vi') ?>">Đã vào ví</a>
                        <?php endif; ?></td>
                    <td><?= tag(requestStatusText($r['status']), $r['status'] !== 'rejected') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$requests): ?>
                <tr><td colspan="5">Bạn chưa gửi yêu cầu nào.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?= pager($hasNext) ?>

</section>

<?php endif; ?>

<?php pageEnd(); ?>